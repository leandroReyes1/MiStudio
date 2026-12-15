<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Pedidos de productos del carrito (recoger en sucursal; preparado para Mercado Pago).
 */
final class OrderRepository extends Repository
{
    private const COLUMNS = 'id, client_id, order_code, client_name, client_phone, client_email, notes, total_amount, '
        . 'pickup_method, delivery_address, payment_method, payment_status, mp_payment_id, status, created_at, updated_at';

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $tenantId, ?string $status = null, ?string $q = null, int $limit = 100): array
    {
        $where = "tenant_id = :tenant_id AND status <> 'draft_unpaid'";
        $params = ['tenant_id' => $tenantId];

        if ($status !== null && $status !== '') {
            $where .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($q !== null && trim($q) !== '') {
            $like = '%' . trim($q) . '%';
            $where .= ' AND (order_code LIKE :q_code OR client_name LIKE :q_name OR client_phone LIKE :q_phone)';
            $params['q_code'] = $like;
            $params['q_name'] = $like;
            $params['q_phone'] = $like;
        }

        $rows = $this->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM product_orders WHERE {$where} ORDER BY id DESC LIMIT :limit",
            $params + ['limit' => $limit],
        );

        return $this->attachItems($tenantId, array_map($this->hydrate(...), $rows));
    }

    /**
     * Pedidos de un cliente específico (para "Mis compras" y expediente Admin).
     *
     * @param int|list<int> $clientIds
     * @return list<array<string, mixed>>
     */
    public function listByClient(int $tenantId, int|array $clientIds, int $limit = 50): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($clientIds) ? $clientIds : [$clientIds]))));
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = ['tenant_id' => $tenantId, 'limit' => $limit];
        foreach ($ids as $i => $cid) {
            $k = "cid_{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = $cid;
        }
        $in = implode(', ', $placeholders);

        $rows = $this->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM product_orders
             WHERE tenant_id = :tenant_id AND status <> 'draft_unpaid' AND client_id IN ({$in})
             ORDER BY id DESC LIMIT :limit",
            $params,
        );

        return $this->attachItems($tenantId, array_map($this->hydrate(...), $rows));
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM product_orders WHERE tenant_id = :tenant_id AND id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        if ($row === null) {
            return null;
        }

        return $this->attachItems($tenantId, [$this->hydrate($row)])[0];
    }

    /**
     * @param array<string, mixed>       $order
     * @param list<array<string, mixed>> $items
     */
    public function create(int $tenantId, array $order, array $items): int
    {
        $tmpCode = 'TMP-' . bin2hex(random_bytes(6));

        $orderId = $this->insertRow('product_orders', $tenantId, [
            'client_id'        => $order['client_id'],
            'order_code'       => $tmpCode,
            'client_name'      => $order['client_name'],
            'client_phone'     => $order['client_phone'],
            'client_email'     => $order['client_email'] ?? null,
            'notes'            => $order['notes'],
            'total_amount'     => $order['total_amount'],
            'pickup_method'    => $order['pickup_method'] ?? 'branch_pickup',
            'delivery_address' => isset($order['delivery_address']) && is_array($order['delivery_address'])
                ? (string) json_encode($order['delivery_address'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
            'payment_method'   => $order['payment_method'] ?? 'mercado_pago',
            'payment_status'   => $order['payment_status'] ?? 'pending',
            'status'           => $order['status'] ?? 'pending',
        ]);

        $status = (string) ($order['status'] ?? 'pending');
        $code = $status === 'draft_unpaid'
            ? sprintf('DRAFT-%06d', $orderId)
            : sprintf('P-%06d', $orderId);
        $this->updateRow('product_orders', $tenantId, $orderId, ['order_code' => $code]);

        foreach ($items as $item) {
            $this->insertRow('product_order_items', $tenantId, [
                'order_id'     => $orderId,
                'product_id'   => $item['product_id'],
                'product_name' => $item['product_name'],
                'unit_price'   => $item['unit_price'],
                'quantity'     => $item['quantity'],
                'line_total'   => $item['line_total'],
            ]);
        }

        return $orderId;
    }

    public function updateStatus(int $tenantId, int $id, string $status, ?string $paymentStatus = null): void
    {
        $data = ['status' => $status];
        if ($paymentStatus !== null) {
            $data['payment_status'] = $paymentStatus;
        }
        $this->updateRow('product_orders', $tenantId, $id, $data);
    }

    /** @return array<string, mixed> */
    public function summary(int $tenantId): array
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'pending'), 0)   AS pending,
                    COALESCE(SUM(status = 'ready'), 0)     AS ready,
                    COALESCE(SUM(status = 'delivered'), 0) AS delivered,
                    COALESCE(SUM(status = 'cancelled'), 0) AS cancelled,
                    COALESCE(SUM(CASE WHEN status IN ('pending', 'ready', 'delivered') THEN total_amount END), 0) AS estimated_revenue,
                    COALESCE(SUM(CASE WHEN status = 'delivered' THEN total_amount END), 0) AS delivered_revenue
             FROM product_orders
             WHERE tenant_id = :tenant_id AND status <> 'draft_unpaid'",
            ['tenant_id' => $tenantId],
        ) ?? [];

        $summary = array_map('intval', array_diff_key($row, array_flip(['estimated_revenue', 'delivered_revenue'])));
        $summary['active'] = $summary['pending'] + $summary['ready'];
        $summary['estimated_revenue'] = (float) ($row['estimated_revenue'] ?? 0);
        $summary['delivered_revenue'] = (float) ($row['delivered_revenue'] ?? 0);

        return $summary;
    }

    /**
     * @param list<array<string, mixed>> $orders
     * @return list<array<string, mixed>>
     */
    private function attachItems(int $tenantId, array $orders): array
    {
        if ($orders === []) {
            return [];
        }

        $ids = array_column($orders, 'id');
        $placeholders = [];
        $params = ['tenant_id' => $tenantId];
        foreach ($ids as $i => $oid) {
            $key = 'o' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = (int) $oid;
        }

        $rows = $this->fetchAll(
            'SELECT id, order_id, product_id, product_name, unit_price, quantity, line_total
             FROM product_order_items
             WHERE tenant_id = :tenant_id AND order_id IN (' . implode(',', $placeholders) . ')
             ORDER BY id ASC',
            $params,
        );

        $grouped = [];
        foreach ($rows as $r) {
            $grouped[(int) $r['order_id']][] = [
                'id'           => (int) $r['id'],
                'product_id'   => $r['product_id'] !== null ? (int) $r['product_id'] : null,
                'product_name' => (string) $r['product_name'],
                'unit_price'   => (float) $r['unit_price'],
                'quantity'     => (int) $r['quantity'],
                'line_total'   => (float) $r['line_total'],
            ];
        }

        return array_map(static function (array $o) use ($grouped): array {
            $o['items'] = $grouped[$o['id']] ?? [];

            return $o;
        }, $orders);
    }

    /**
     * Valida que los productos de un borrador online sigan teniendo inventario disponible antes de cobrar.
     * Devuelve el nombre del producto faltante o null si hay stock suficiente.
     */
    public function findInsufficientStockProductName(int $tenantId, int $orderId): ?string
    {
        $row = $this->fetchOne(
            'SELECT i.product_name
             FROM product_order_items i
             LEFT JOIN products p ON p.id = i.product_id AND p.tenant_id = i.tenant_id
             WHERE i.tenant_id = :tenant_id AND i.order_id = :order_id
               AND (p.id IS NULL OR p.is_active = 0 OR p.stock_quantity < i.quantity)
             LIMIT 1',
            ['tenant_id' => $tenantId, 'order_id' => $orderId],
        );

        return $row !== null ? (string) $row['product_name'] : null;
    }

    /**
     * Promueve un borrador de pago en línea (`draft_unpaid`) a pedido activo (`pending` + `paid`),
     * asigna folio visible `P-00000X` y descuenta inventario de forma atómica e idempotente.
     * Si el pedido ya estaba activo (no borrador), solo marca `paid` sin volver a descontar stock.
     *
     * @return array{promoted: bool, order: array<string, mixed>|null}
     */
    public function promoteDraftAndMarkPaidOnline(int $tenantId, int $id, ?string $mpPaymentId): array
    {
        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }

        try {
            $row = $this->fetchOne(
                'SELECT id, status, payment_status FROM product_orders WHERE tenant_id = :tenant_id AND id = :id LIMIT 1 FOR UPDATE',
                ['tenant_id' => $tenantId, 'id' => $id],
            );

            if ($row === null || (string) $row['payment_status'] === 'refunded') {
                if ($ownTx) {
                    $this->db->commit();
                }

                return ['promoted' => false, 'order' => $this->find($tenantId, $id)];
            }

            $promoted = false;
            if ((string) $row['status'] === 'draft_unpaid') {
                $visibleCode = sprintf('P-%06d', $id);
                $this->run(
                    "UPDATE product_orders
                     SET order_code = :order_code,
                         status = 'pending',
                         payment_method = 'mercado_pago',
                         payment_status = 'paid',
                         mp_payment_id = COALESCE(:mp_payment_id, mp_payment_id)
                     WHERE tenant_id = :tenant_id AND id = :id",
                    [
                        'order_code'    => $visibleCode,
                        'mp_payment_id' => $mpPaymentId,
                        'tenant_id'     => $tenantId,
                        'id'            => $id,
                    ],
                );

                $items = $this->fetchAll(
                    'SELECT product_id, quantity FROM product_order_items WHERE tenant_id = :tenant_id AND order_id = :order_id',
                    ['tenant_id' => $tenantId, 'order_id' => $id],
                );
                foreach ($items as $item) {
                    $pid = (int) ($item['product_id'] ?? 0);
                    $qty = (int) ($item['quantity'] ?? 0);
                    if ($pid > 0 && $qty > 0) {
                        $this->run(
                            'UPDATE products
                             SET stock_quantity = GREATEST(0, stock_quantity - :qty)
                             WHERE tenant_id = :tenant_id AND id = :id',
                            ['qty' => $qty, 'tenant_id' => $tenantId, 'id' => $pid],
                        );
                    }
                }
                $promoted = true;
            } else {
                // Nunca revive un pedido ya reembolsado (webhooks tardíos de Mercado Pago)
                $this->run(
                    "UPDATE product_orders
                     SET payment_method = 'mercado_pago',
                         payment_status = 'paid',
                         mp_payment_id = COALESCE(:mp_payment_id, mp_payment_id)
                     WHERE tenant_id = :tenant_id AND id = :id AND payment_status <> 'refunded'",
                    ['mp_payment_id' => $mpPaymentId, 'tenant_id' => $tenantId, 'id' => $id],
                );
            }

            if ($ownTx) {
                $this->db->commit();
            }

            return ['promoted' => $promoted, 'order' => $this->find($tenantId, $id)];
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function markPaidOnline(int $tenantId, int $id, ?string $mpPaymentId): void
    {
        $this->promoteDraftAndMarkPaidOnline($tenantId, $id, $mpPaymentId);
    }

    /**
     * Marca un borrador (`draft_unpaid`) como rechazado sin promoverlo jamás a pedido activo
     * ni descontar inventario. Permite que el polling del cliente detecte el rechazo al instante.
     */
    public function markDraftRejected(int $tenantId, int $id, ?string $mpPaymentId = null): void
    {
        $this->run(
            "UPDATE product_orders
             SET payment_status = 'rejected',
                 mp_payment_id = COALESCE(:mp_payment_id, mp_payment_id)
             WHERE tenant_id = :tenant_id
               AND id = :id
               AND status = 'draft_unpaid'
               AND payment_status <> 'paid'",
            ['mp_payment_id' => $mpPaymentId, 'tenant_id' => $tenantId, 'id' => $id],
        );
    }

    public function markRefunded(int $tenantId, int $id): void
    {
        $this->run(
            "UPDATE product_orders SET payment_status = 'refunded' WHERE tenant_id = :tenant_id AND id = :id",
            ['tenant_id' => $tenantId, 'id' => $id],
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['client_id'] = $row['client_id'] !== null ? (int) $row['client_id'] : null;
        $row['total_amount'] = (float) $row['total_amount'];
        if (isset($row['delivery_address']) && is_string($row['delivery_address']) && $row['delivery_address'] !== '') {
            $decoded = json_decode($row['delivery_address'], true);
            $row['delivery_address'] = is_array($decoded) ? $decoded : null;
        } elseif (!is_array($row['delivery_address'] ?? null)) {
            $row['delivery_address'] = null;
        }

        return $row;
    }
}
