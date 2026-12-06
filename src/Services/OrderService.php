<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ClientRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Support\BookingPolicy;
use App\Support\Transaction;
use App\Support\Validator;

/**
 * Gestión de pedidos del carrito de productos (recoger en sucursal).
 * Los precios siempre se toman del catálogo en servidor para evitar alteraciones.
 */
final class OrderService
{
    public const STATUSES = ['pending', 'ready', 'delivered', 'cancelled'];

    public const STATUS_LABELS = [
        'pending'   => 'Pendiente',
        'ready'     => 'Listo para recoger',
        'delivered' => 'Entregado',
        'cancelled' => 'Cancelado',
    ];

    private const TRANSITIONS = [
        'pending'   => ['ready', 'delivered', 'cancelled'],
        'ready'     => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ProductRepository $products,
        private readonly ClientRepository $clients,
        private readonly Transaction $transaction,
        private readonly BookingPolicy $policy,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @return array{orders: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function list(int $tenantId, array $query): array
    {
        $v = new Validator($query);
        $status = $v->in('status', self::STATUSES);
        $q = $v->string('q', max: 120);
        $v->validate();

        return [
            'orders'  => array_map($this->withLabels(...), $this->orders->list($tenantId, $status, $q)),
            'summary' => $this->orders->summary($tenantId),
        ];
    }

    /** @return array<string, mixed> */
    public function get(int $tenantId, int $id): array
    {
        $order = $this->orders->find($tenantId, $id);
        if ($order === null) {
            throw new NotFoundException('El pedido no existe.');
        }

        return $this->withLabels($order);
    }

    /**
     * Historial de compras de un cliente autenticado ("Mis compras").
     *
     * @return list<array<string, mixed>>
     */
    public function listForClient(int $tenantId, int $clientId): array
    {
        return array_map(function (array $order): array {
            $order = $this->withLabels($order);
            $order['can_cancel'] = $order['status'] === 'pending';

            return $order;
        }, $this->orders->listByClient($tenantId, $clientId));
    }

    /**
     * Permite a un cliente autenticado cancelar su propio pedido mientras siga pendiente.
     *
     * @return array<string, mixed>
     */
    public function cancelForClient(int $tenantId, int $clientId, int $orderId): array
    {
        $order = $this->orders->find($tenantId, $orderId);
        if ($order === null || (int) $order['client_id'] !== $clientId) {
            throw new NotFoundException('El pedido no existe.');
        }

        if ($order['status'] !== 'pending') {
            throw new ConflictException(
                'Solo puedes cancelar un pedido mientras sigue pendiente.',
                'CANNOT_CANCEL',
            );
        }

        $this->orders->updateStatus($tenantId, $orderId, 'cancelled');
        $updated = $this->get($tenantId, $orderId);
        $updated['can_cancel'] = false;

        return $updated;
    }

    /**
     * Crea un pedido público desde el carrito (recoger en sucursal).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createPublic(int $tenantId, array $input, ?int $authenticatedClientId = null): array
    {
        $v = new Validator($input);
        $clientName = $v->string('client_name', required: true, min: 2, max: 120);
        $clientPhone = $v->phone('client_phone', required: true, countryCode: $this->policy->countryCode);
        $clientEmail = $v->email('client_email');
        $paymentMethod = $v->in('payment_method', ['pay_at_branch', 'mercado_pago']) ?? 'pay_at_branch';
        $notes = $v->string('notes', max: 500);
        $v->validate();

        $rawItems = $input['items'] ?? null;
        if (!is_array($rawItems) || $rawItems === []) {
            throw new ValidationException(['items' => 'Agrega al menos un producto al carrito.']);
        }
        if (count($rawItems) > 50) {
            throw new ValidationException(['items' => 'Máximo 50 productos distintos por pedido.']);
        }

        // Agrupa cantidades por product_id y verifica cada producto en servidor.
        $qtyByProduct = [];
        foreach ($rawItems as $idx => $row) {
            if (!is_array($row)) {
                throw new ValidationException(["items.{$idx}" => 'Artículo inválido.']);
            }
            $pid = filter_var($row['product_id'] ?? null, FILTER_VALIDATE_INT);
            $qty = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($pid === false || $pid < 1 || $qty === false || $qty < 1 || $qty > 99) {
                throw new ValidationException(['items' => 'Verifica las cantidades de tu carrito (1 a 99 por producto).']);
            }
            $qtyByProduct[$pid] = min(99, ($qtyByProduct[$pid] ?? 0) + $qty);
        }

        $resolvedItems = [];
        $total = 0.0;
        foreach ($qtyByProduct as $pid => $qty) {
            $product = $this->products->find($tenantId, $pid);
            if ($product === null || !$product['is_active']) {
                throw new NotFoundException('Uno de los productos de tu carrito ya no está disponible.');
            }
            $unit = (float) $product['price'];
            $line = round($unit * $qty, 2);
            $total = round($total + $line, 2);
            $resolvedItems[] = [
                'product_id'   => $pid,
                'product_name' => (string) $product['name'],
                'unit_price'   => $unit,
                'quantity'     => $qty,
                'line_total'   => $line,
            ];
        }

        $orderId = $this->transaction->run(function () use ($tenantId, $authenticatedClientId, $clientName, $clientPhone, $clientEmail, $paymentMethod, $notes, $total, $resolvedItems): int {
            $clientId = $authenticatedClientId ?? $this->clients->upsertByPhone($tenantId, (string) $clientName, (string) $clientPhone);

            return $this->orders->create($tenantId, [
                'client_id'      => $clientId,
                'client_name'    => (string) $clientName,
                'client_phone'   => (string) $clientPhone,
                'client_email'   => $clientEmail,
                'notes'          => $notes,
                'total_amount'   => $total,
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'status'         => 'pending',
            ], $resolvedItems);
        });

        $order = $this->get($tenantId, $orderId);

        return [
            'id'             => $order['id'],
            'code'           => $order['order_code'],
            'status'         => $order['status'],
            'status_label'   => $order['status_label'],
            'pickup_label'   => $order['pickup_label'],
            'payment_method' => $order['payment_method'],
            'payment_status' => $order['payment_status'],
            'payment_label'  => $order['payment_label'],
            'total_amount'   => $order['total_amount'],
            'notes'          => $order['notes'],
            'client'         => ['name' => $order['client_name'], 'phone' => $order['client_phone'], 'email' => $order['client_email']],
            'items'          => $order['items'],
            'created_at'     => $order['created_at'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function changeStatus(int $tenantId, int $id, array $input): array
    {
        $v = new Validator($input);
        $to = $v->in('status', self::STATUSES, required: true);
        $v->validate();

        $order = $this->get($tenantId, $id);
        $from = (string) $order['status'];

        if ($from === $to) {
            return $order;
        }

        if (!in_array($to, self::TRANSITIONS[$from], true)) {
            throw new ConflictException(
                sprintf('No se puede cambiar un pedido "%s" a "%s".', self::STATUS_LABELS[$from], self::STATUS_LABELS[$to]),
                'INVALID_TRANSITION',
                ['from' => $from, 'to' => $to, 'allowed' => self::TRANSITIONS[$from]],
            );
        }

        $paymentStatus = $to === 'delivered' ? 'paid' : null;
        $this->orders->updateStatus($tenantId, $id, (string) $to, $paymentStatus);

        return $this->get($tenantId, $id);
    }

    /**
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    private function withLabels(array $order): array
    {
        $order['status_label'] = self::STATUS_LABELS[$order['status']] ?? $order['status'];
        $order['pickup_label'] = 'Recoger en sucursal';
        $order['payment_label'] = $order['payment_method'] === 'mercado_pago'
            ? 'Mercado Pago'
            : 'Pago al recoger en sucursal';

        return $order;
    }
}
