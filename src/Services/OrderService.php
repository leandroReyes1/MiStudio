<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ClientRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\TenantRepository;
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

    public const PROPERTY_TYPES = ['casa', 'departamento', 'residencia', 'oficina'];

    public const PROPERTY_LABELS = [
        'casa'         => 'Casa',
        'departamento' => 'Departamento',
        'residencia'   => 'Residencia / Privada',
        'oficina'      => 'Oficina / Local',
    ];

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ProductRepository $products,
        private readonly ClientRepository $clients,
        private readonly TenantRepository $tenants,
        private readonly ClientAddressService $addresses,
        private readonly MercadoPagoService $mercadoPago,
        private readonly NotificationService $notifications,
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

        // Reembolso automático en Mercado Pago ANTES de cancelar (si falla, el pedido no se cancela)
        $refund = $this->mercadoPago->refundProductOrder($tenantId, $order);

        $this->transaction->run(function () use ($tenantId, $orderId, $order): void {
            $this->orders->updateStatus($tenantId, $orderId, 'cancelled');
            $this->restoreOrderStock($tenantId, $order['items'] ?? []);
        });
        $updated = $this->get($tenantId, $orderId);
        $updated['can_cancel'] = false;
        $updated['refund'] = $refund;

        return $updated;
    }

    /**
     * Crea un pedido público desde el carrito:
     *  - Si `payment_method === 'mercado_pago'`: crea solo una orden preliminar oculta (`status = 'draft_unpaid'`)
     *    sin descontar inventario ni notificar aún; se promueve a pedido activo (`pending` + `paid` + folio `P-00000X`)
     *    al aprobarse el pago en Mercado Pago (Brick o Webhook).
     *  - Si `payment_method === 'cash'`: valida que el estudio acepte efectivo para la modalidad de entrega elegida,
     *    descuenta inventario de inmediato, crea el pedido activo (`pending` + `cash_pending`) y dispara notificaciones.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createPublic(int $tenantId, array $input, ?int $authenticatedClientId = null, ?int $globalUserId = null): array
    {
        $tenant = $this->tenants->findById($tenantId);
        if ($tenant === null) {
            throw new NotFoundException('El estudio no existe.');
        }

        $mpEnabled = !empty($tenant['mp_connected_at']) && !empty($tenant['mp_public_key']);
        $pickupEnabled = array_key_exists('products_pickup_enabled', $tenant) ? (bool) $tenant['products_pickup_enabled'] : true;
        $deliveryEnabled = (bool) ($tenant['products_delivery_enabled'] ?? false);
        $cashPickupEnabled = (bool) ($tenant['store_cash_pickup_enabled'] ?? false);
        $cashDeliveryEnabled = (bool) ($tenant['store_cash_delivery_enabled'] ?? false);

        $v = new Validator($input);
        $clientName = $v->string('client_name', required: true, min: 2, max: 120);
        $clientPhone = $v->phone('client_phone', required: true, countryCode: $this->policy->countryCode);
        $clientEmail = $v->email('client_email');
        $defaultPickup = $pickupEnabled ? 'branch_pickup' : 'home_delivery';
        $pickupMethod = $v->in('pickup_method', ['branch_pickup', 'home_delivery']) ?? $defaultPickup;
        $requestedPayment = $v->in('payment_method', ['mercado_pago', 'cash']);
        $notes = $v->string('notes', max: 500);

        if ($pickupMethod === 'branch_pickup' && !$pickupEnabled) {
            $v->addError('pickup_method', 'Este estudio solo ofrece entrega a domicilio para productos.');
        }
        if ($pickupMethod === 'home_delivery' && !$deliveryEnabled) {
            $v->addError('pickup_method', 'Este estudio solo ofrece recoger en sucursal para productos.');
        }

        $cashAllowed = $pickupMethod === 'home_delivery' ? $cashDeliveryEnabled : $cashPickupEnabled;
        $paymentMethod = $requestedPayment ?? ($mpEnabled ? 'mercado_pago' : ($cashAllowed ? 'cash' : 'mercado_pago'));

        if ($paymentMethod === 'cash' && !$cashAllowed) {
            $v->addError(
                'payment_method',
                $pickupMethod === 'home_delivery'
                    ? 'El pago en efectivo no está habilitado para entrega a domicilio.'
                    : 'El pago en efectivo no está habilitado para recoger en sucursal.',
            );
        }

        $v->validate();

        if ($paymentMethod === 'mercado_pago' && !$mpEnabled) {
            throw new ConflictException(
                'Este estudio aún no ha conectado su cuenta de Mercado Pago para recibir pagos en línea de productos.',
                'MP_NOT_CONNECTED',
            );
        }

        $deliveryAddress = null;
        if ($pickupMethod === 'home_delivery') {
            $addressId = filter_var($input['address_id'] ?? null, FILTER_VALIDATE_INT);
            if ($addressId !== false && $addressId > 0 && $authenticatedClientId !== null) {
                $saved = $this->addresses->findOwnedOrFail($tenantId, $authenticatedClientId, $globalUserId, (int) $addressId);
                $deliveryAddress = [
                    'label'         => $saved['label'] ?? null,
                    'street'        => $saved['street'],
                    'ext_number'    => $saved['ext_number'],
                    'int_number'    => $saved['int_number'] ?? null,
                    'property_type' => $saved['property_type'],
                    'neighborhood'  => $saved['neighborhood'],
                    'cross_streets' => $saved['cross_streets'] ?? null,
                    'city'          => $saved['city'],
                    'state'         => $saved['state'],
                    'postal_code'   => $saved['postal_code'],
                ];
            } else {
                $rawAddr = is_array($input['delivery_address'] ?? null) ? $input['delivery_address'] : [];
                $deliveryAddress = ClientAddressService::validateAddress($rawAddr);
                if ($authenticatedClientId !== null) {
                    // Guardar en "Mis direcciones" nunca debe bloquear la compra
                    try {
                        $this->addresses->saveIfNew($tenantId, $authenticatedClientId, $globalUserId, $deliveryAddress);
                    } catch (\Throwable $e) {
                        error_log('[OrderService] No se pudo guardar la dirección del cliente: ' . $e->getMessage());
                    }
                }
            }
        }

        $rawItems = $input['items'] ?? null;
        if (!is_array($rawItems) || $rawItems === []) {
            throw new ValidationException(['items' => 'Agrega al menos un producto al carrito.']);
        }
        if (count($rawItems) > 50) {
            throw new ValidationException(['items' => 'Máximo 50 productos distintos por pedido.']);
        }

        // Agrupa cantidades por product_id y verifica cada producto + stock en servidor.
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
            $available = (int) ($product['stock_quantity'] ?? 0);
            if ($available < $qty) {
                throw new ConflictException(
                    $available <= 0
                        ? sprintf('"%s" está agotado por el momento.', $product['name'])
                        : sprintf('Solo quedan %d unidad(es) disponibles de "%s".', $available, $product['name']),
                    'INSUFFICIENT_STOCK',
                );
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

        $isCash = $paymentMethod === 'cash';

        $orderId = $this->transaction->run(function () use ($tenantId, $authenticatedClientId, $clientName, $clientPhone, $clientEmail, $pickupMethod, $deliveryAddress, $paymentMethod, $isCash, $notes, $total, $resolvedItems): int {
            if ($isCash) {
                foreach ($resolvedItems as $item) {
                    if (!$this->products->decrementStock($tenantId, (int) $item['product_id'], (int) $item['quantity'])) {
                        throw new ConflictException(
                            sprintf('Ya no hay suficientes unidades disponibles de "%s". Actualiza tu carrito.', $item['product_name']),
                            'INSUFFICIENT_STOCK',
                        );
                    }
                }
            }

            $clientId = $authenticatedClientId ?? $this->clients->upsertByPhone($tenantId, (string) $clientName, (string) $clientPhone);

            return $this->orders->create($tenantId, [
                'client_id'        => $clientId,
                'client_name'      => (string) $clientName,
                'client_phone'     => (string) $clientPhone,
                'client_email'     => $clientEmail,
                'notes'            => $notes,
                'total_amount'     => $total,
                'pickup_method'    => $pickupMethod,
                'delivery_address' => $deliveryAddress,
                'payment_method'   => $paymentMethod,
                'payment_status'   => $isCash ? 'cash_pending' : 'pending',
                'status'           => $isCash ? 'pending' : 'draft_unpaid',
            ], $resolvedItems);
        });

        $order = $this->get($tenantId, $orderId);

        if ($isCash) {
            $this->notifications->notifyOrderCreated($tenantId, $order);
        }

        return [
            'id'                    => $order['id'],
            'code'                  => $order['order_code'],
            'order_code'            => $order['order_code'],
            'status'                => $order['status'],
            'status_label'          => $order['status_label'],
            'pickup_method'         => $order['pickup_method'],
            'pickup_label'          => $order['pickup_label'],
            'delivery_address'      => $order['delivery_address'],
            'delivery_address_text' => $order['delivery_address_text'],
            'payment_method'        => $order['payment_method'],
            'payment_status'        => $order['payment_status'],
            'payment_label'         => $order['payment_label'],
            'total_amount'          => $order['total_amount'],
            'notes'                 => $order['notes'],
            'client'                => ['name' => $order['client_name'], 'phone' => $order['client_phone'], 'email' => $order['client_email']],
            'items'                 => $order['items'],
            'created_at'            => $order['created_at'],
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

        if (!isset(self::TRANSITIONS[$from]) || !in_array($to, self::TRANSITIONS[$from], true)) {
            throw new ConflictException(
                sprintf('No se puede cambiar un pedido "%s" a "%s".', self::STATUS_LABELS[$from] ?? $from, self::STATUS_LABELS[$to] ?? (string) $to),
                'INVALID_TRANSITION',
                ['from' => $from, 'to' => $to, 'allowed' => self::TRANSITIONS[$from] ?? []],
            );
        }

        $paymentStatus = $to === 'delivered' ? 'paid' : null;

        // Cancelación de un pedido pagado en línea: reembolso automático en Mercado Pago antes de cancelar
        $refund = null;
        if ($to === 'cancelled') {
            $refund = $this->mercadoPago->refundProductOrder($tenantId, $order);
        }

        $this->transaction->run(function () use ($tenantId, $id, $to, $from, $paymentStatus, $order): void {
            $this->orders->updateStatus($tenantId, $id, (string) $to, $paymentStatus);
            if ($to === 'cancelled' && $from !== 'cancelled') {
                $this->restoreOrderStock($tenantId, $order['items'] ?? []);
            }
        });

        $updated = $this->get($tenantId, $id);
        if ($refund !== null) {
            $updated['refund'] = $refund;
        }

        return $updated;
    }

    /** @param list<array<string, mixed>> $items */
    private function restoreOrderStock(int $tenantId, array $items): void
    {
        foreach ($items as $item) {
            if (!empty($item['product_id']) && !empty($item['quantity'])) {
                $this->products->incrementStock($tenantId, (int) $item['product_id'], (int) $item['quantity']);
            }
        }
    }

    /**
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    public static function enrichOrder(array $order): array
    {
        $isDelivery = ($order['pickup_method'] ?? 'branch_pickup') === 'home_delivery';
        $method = (string) ($order['payment_method'] ?? 'mercado_pago');
        $payStatus = (string) ($order['payment_status'] ?? '');

        $order['code'] = $order['order_code'] ?? sprintf('P-%06d', (int) ($order['id'] ?? 0));
        $order['status_label'] = ($isDelivery && ($order['status'] ?? '') === 'ready')
            ? 'Listo para envío'
            : (self::STATUS_LABELS[$order['status']] ?? $order['status']);
        $order['pickup_label'] = $isDelivery ? 'Entrega a domicilio' : 'Recoger en sucursal';
        $order['payment_label'] = match ($payStatus) {
            'refunded'     => 'Reembolsado a tu tarjeta (Mercado Pago)',
            'rejected'     => 'Pago rechazado por el banco o medio de pago',
            'paid'         => $method === 'cash' ? 'Pagado en efectivo' : 'Pagado en línea (Mercado Pago)',
            'cash_pending' => $isDelivery ? 'Efectivo · Cobrar a domicilio' : 'Efectivo · Cobrar en sucursal',
            default        => match ($method) {
                'cash'         => $isDelivery ? 'Efectivo · Cobrar a domicilio' : 'Efectivo · Cobrar en sucursal',
                'mercado_pago' => 'Pago en línea pendiente (Mercado Pago)',
                default        => 'Pago al recoger en sucursal',
            },
        };
        $order['is_refunded'] = $payStatus === 'refunded';
        $order['delivery_address_text'] = self::formatDeliveryAddress($order['delivery_address'] ?? null);

        return $order;
    }

    /**
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    private function withLabels(array $order): array
    {
        return self::enrichOrder($order);
    }

    /** @param mixed $addr */
    private static function formatDeliveryAddress(mixed $addr): ?string
    {
        if (!is_array($addr)) {
            return null;
        }
        $type = self::PROPERTY_LABELS[(string) ($addr['property_type'] ?? '')] ?? (string) ($addr['property_type'] ?? '');
        $line1 = trim((string) ($addr['street'] ?? '') . ' #' . (string) ($addr['ext_number'] ?? ''));
        if (!empty($addr['int_number'])) {
            $line1 .= ' Int. ' . trim((string) $addr['int_number']);
        }
        if ($type !== '') {
            $line1 .= ' (' . $type . ')';
        }
        $parts = array_filter([
            $line1,
            !empty($addr['neighborhood']) ? 'Col. ' . trim((string) $addr['neighborhood']) : null,
            !empty($addr['cross_streets']) ? 'Entre calles / Ref: ' . trim((string) $addr['cross_streets']) : null,
            trim(implode(', ', array_filter([
                trim((string) ($addr['city'] ?? '')),
                trim((string) ($addr['state'] ?? '')),
                !empty($addr['postal_code']) ? 'C.P. ' . trim((string) $addr['postal_code']) : null,
            ]))),
        ]);

        return $parts !== [] ? implode(' · ', $parts) : null;
    }
}
