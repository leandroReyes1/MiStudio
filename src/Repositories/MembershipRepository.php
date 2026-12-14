<?php

declare(strict_types=1);

namespace App\Repositories;

final class MembershipRepository extends Repository
{
    private const WRITABLE = [
        'service_id', 'name', 'description', 'sessions_count', 'price', 'validity_days', 'is_active',
    ];

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId, bool $onlyActive = false): array
    {
        $sql = 'SELECT m.*, s.name AS service_name, s.duration_minutes AS service_duration_minutes, s.price AS service_price
                FROM memberships m
                INNER JOIN services s ON s.tenant_id = m.tenant_id AND s.id = m.service_id
                WHERE m.tenant_id = :tenant_id'
            . ($onlyActive ? ' AND m.is_active = 1' : '')
            . ' ORDER BY m.id DESC';

        return array_map($this->hydratePlan(...), $this->fetchAll($sql, ['tenant_id' => $tenantId]));
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT m.*, s.name AS service_name, s.duration_minutes AS service_duration_minutes, s.price AS service_price
             FROM memberships m
             INNER JOIN services s ON s.tenant_id = m.tenant_id AND s.id = m.service_id
             WHERE m.tenant_id = :tenant_id AND m.id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydratePlan($row);
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, array $data): int
    {
        return $this->insertRow('memberships', $tenantId, self::only($data, self::WRITABLE));
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, array $data): void
    {
        $this->updateRow('memberships', $tenantId, $id, self::only($data, self::WRITABLE));
    }

    public function delete(int $tenantId, int $id): bool
    {
        return $this->deleteRow('memberships', $tenantId, $id) > 0;
    }

    /** Expira automáticamente membresías vencidas o agotadas. */
    public function syncExpired(int $tenantId): void
    {
        $this->run(
            "UPDATE client_memberships
             SET status = 'expired'
             WHERE tenant_id = :tenant_id AND status = 'active' AND expires_at < NOW()",
            ['tenant_id' => $tenantId],
        );
        $this->run(
            "UPDATE client_memberships
             SET status = 'exhausted'
             WHERE tenant_id = :tenant_id AND status = 'active' AND sessions_used >= sessions_total",
            ['tenant_id' => $tenantId],
        );
    }

    /** @param array<string, mixed> $data */
    public function createClientMembership(int $tenantId, array $data): int
    {
        $allowed = [
            'membership_id', 'client_id', 'service_id', 'membership_name',
            'sessions_total', 'sessions_used', 'price_paid', 'payment_status',
            'mp_payment_id', 'starts_at', 'expires_at', 'status',
        ];

        return $this->insertRow('client_memberships', $tenantId, self::only($data, $allowed));
    }

    /** @return array<string, mixed>|null */
    public function findClientMembership(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT cm.*, s.name AS service_name, s.duration_minutes AS service_duration_minutes,
                    c.name AS client_name, c.phone AS client_phone, c.email AS client_email
             FROM client_memberships cm
             INNER JOIN services s ON s.tenant_id = cm.tenant_id AND s.id = cm.service_id
             INNER JOIN clients c ON c.tenant_id = cm.tenant_id AND c.id = cm.client_id
             WHERE cm.tenant_id = :tenant_id AND cm.id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrateClientMembership($row);
    }

    public function activateClientMembership(int $tenantId, int $id, ?string $mpPaymentId, string $startsAt, string $expiresAt): void
    {
        $this->run(
            "UPDATE client_memberships
             SET payment_status = 'paid',
                 status = 'active',
                 mp_payment_id = COALESCE(:mp_payment_id, mp_payment_id),
                 starts_at = :starts_at,
                 expires_at = :expires_at
             WHERE tenant_id = :tenant_id AND id = :id",
            [
                'mp_payment_id' => $mpPaymentId,
                'starts_at'     => $startsAt,
                'expires_at'    => $expiresAt,
                'tenant_id'     => $tenantId,
                'id'            => $id,
            ],
        );
    }

    /**
     * @param int|list<int> $clientIds
     * @return list<array<string, mixed>>
     */
    public function listForClient(int $tenantId, int|array $clientIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($clientIds) ? $clientIds : [$clientIds]))));
        if ($ids === []) {
            return [];
        }

        $this->syncExpired($tenantId);

        $placeholders = [];
        $params = ['tenant_id' => $tenantId];
        foreach ($ids as $i => $cid) {
            $k = "cid_{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = $cid;
        }
        $in = implode(', ', $placeholders);

        $rows = $this->fetchAll(
            "SELECT cm.*, COALESCE(s.name, 'Servicio') AS service_name, s.duration_minutes AS service_duration_minutes
             FROM client_memberships cm
             LEFT JOIN services s ON s.tenant_id = cm.tenant_id AND s.id = cm.service_id
             WHERE cm.tenant_id = :tenant_id AND cm.client_id IN ({$in})
               AND cm.payment_status = 'paid'
             ORDER BY FIELD(cm.status, 'active', 'exhausted', 'expired', 'cancelled'), cm.expires_at ASC",
            $params,
        );

        return array_map($this->hydrateClientMembership(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function findActiveForClientService(int $tenantId, int $clientId, int $serviceId): ?array
    {
        $this->syncExpired($tenantId);
        $row = $this->fetchOne(
            "SELECT cm.*, s.name AS service_name, s.duration_minutes AS service_duration_minutes
             FROM client_memberships cm
             INNER JOIN services s ON s.tenant_id = cm.tenant_id AND s.id = cm.service_id
             WHERE cm.tenant_id = :tenant_id AND cm.client_id = :client_id AND cm.service_id = :service_id
               AND cm.status = 'active' AND cm.payment_status = 'paid'
               AND cm.expires_at >= NOW() AND cm.sessions_used < cm.sessions_total
             ORDER BY cm.expires_at ASC LIMIT 1",
            ['tenant_id' => $tenantId, 'client_id' => $clientId, 'service_id' => $serviceId],
        );

        return $row === null ? null : $this->hydrateClientMembership($row);
    }

    public function consumeSession(int $tenantId, int $clientMembershipId): bool
    {
        $affected = $this->run(
            "UPDATE client_memberships
             SET sessions_used = sessions_used + 1,
                 status = IF(sessions_used + 1 >= sessions_total, 'exhausted', 'active')
             WHERE tenant_id = :tenant_id AND id = :id
               AND status = 'active' AND payment_status = 'paid'
               AND expires_at >= NOW() AND sessions_used < sessions_total",
            ['tenant_id' => $tenantId, 'id' => $clientMembershipId],
        );

        return $affected > 0;
    }

    public function refundSession(int $tenantId, int $clientMembershipId): void
    {
        $this->run(
            "UPDATE client_memberships
             SET sessions_used = GREATEST(0, sessions_used - 1),
                 status = IF(expires_at >= NOW() AND GREATEST(0, sessions_used - 1) < sessions_total, 'active', status)
             WHERE tenant_id = :tenant_id AND id = :id AND payment_status = 'paid'",
            ['tenant_id' => $tenantId, 'id' => $clientMembershipId],
        );
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydratePlan(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['service_id'] = (int) $row['service_id'];
        $row['sessions_count'] = (int) $row['sessions_count'];
        $row['price'] = (float) $row['price'];
        $row['validity_days'] = (int) $row['validity_days'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['service_price'] = isset($row['service_price']) ? (float) $row['service_price'] : null;
        $row['service_duration_minutes'] = isset($row['service_duration_minutes']) ? (int) $row['service_duration_minutes'] : null;

        return $row;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydrateClientMembership(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['membership_id'] = (int) $row['membership_id'];
        $row['client_id'] = (int) $row['client_id'];
        $row['service_id'] = (int) $row['service_id'];
        $row['sessions_total'] = (int) $row['sessions_total'];
        $row['sessions_used'] = (int) $row['sessions_used'];
        $row['sessions_remaining'] = max(0, $row['sessions_total'] - $row['sessions_used']);
        $row['price_paid'] = (float) $row['price_paid'];
        $row['service_duration_minutes'] = isset($row['service_duration_minutes']) ? (int) $row['service_duration_minutes'] : null;

        return $row;
    }
}
