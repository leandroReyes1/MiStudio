<?php

declare(strict_types=1);

namespace App\Repositories;

/** Repositorio multi-tenant de suscripciones Web Push (Admin, Staff y Clientes). */
final class PushSubscriptionRepository extends Repository
{
    /**
     * Registra o actualiza una suscripción Web Push por (tenant_id, endpoint_hash).
     *
     * @param array{
     *   user_type: string,
     *   user_id?: string|null,
     *   staff_id?: int|null,
     *   client_id?: int|null,
     *   endpoint: string,
     *   p256dh: string,
     *   auth: string,
     *   user_agent?: string|null
     * } $data
     */
    public function upsert(int $tenantId, array $data): void
    {
        $endpoint = trim($data['endpoint']);
        $hash = hash('sha256', $endpoint);

        $this->run(
            'INSERT INTO push_subscriptions
                (tenant_id, user_type, user_id, staff_id, client_id, endpoint, endpoint_hash, p256dh, auth, user_agent)
             VALUES
                (:tenant_id, :user_type, :user_id, :staff_id, :client_id, :endpoint, :endpoint_hash, :p256dh, :auth, :user_agent)
             ON DUPLICATE KEY UPDATE
                user_type = VALUES(user_type),
                user_id = VALUES(user_id),
                staff_id = VALUES(staff_id),
                client_id = VALUES(client_id),
                p256dh = VALUES(p256dh),
                auth = VALUES(auth),
                user_agent = VALUES(user_agent),
                updated_at = CURRENT_TIMESTAMP',
            [
                'tenant_id'     => $tenantId,
                'user_type'     => $data['user_type'],
                'user_id'       => $data['user_id'] ?? null,
                'staff_id'      => $data['staff_id'] ?? null,
                'client_id'     => $data['client_id'] ?? null,
                'endpoint'      => $endpoint,
                'endpoint_hash' => $hash,
                'p256dh'        => trim($data['p256dh']),
                'auth'          => trim($data['auth']),
                'user_agent'    => isset($data['user_agent']) ? mb_substr((string) $data['user_agent'], 0, 250) : null,
            ],
        );
    }

    public function deleteByEndpoint(int $tenantId, string $endpoint): void
    {
        $hash = hash('sha256', trim($endpoint));
        $this->run(
            'DELETE FROM push_subscriptions WHERE tenant_id = :tenant_id AND endpoint_hash = :hash',
            ['tenant_id' => $tenantId, 'hash' => $hash],
        );
    }

    public function deleteById(int $id): void
    {
        $this->run('DELETE FROM push_subscriptions WHERE id = :id', ['id' => $id]);
    }

    /**
     * Suscripciones del Admin (dueño) y Staff autorizado del estudio.
     *
     * @param list<int> $allowedStaffIds
     * @return list<array<string, mixed>>
     */
    public function listForAdminsAndStaff(int $tenantId, array $allowedStaffIds = [], bool $includeAllStaff = false): array
    {
        if ($includeAllStaff) {
            return $this->fetchAll(
                "SELECT id, user_type, user_id, staff_id, endpoint, p256dh, auth
                 FROM push_subscriptions
                 WHERE tenant_id = :tenant_id AND user_type IN ('admin', 'staff')
                 ORDER BY updated_at DESC",
                ['tenant_id' => $tenantId],
            );
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $allowedStaffIds))));
        if ($ids === []) {
            return $this->fetchAll(
                "SELECT id, user_type, user_id, staff_id, endpoint, p256dh, auth
                 FROM push_subscriptions
                 WHERE tenant_id = :tenant_id AND user_type = 'admin'
                 ORDER BY updated_at DESC",
                ['tenant_id' => $tenantId],
            );
        }

        $placeholders = [];
        $params = ['tenant_id' => $tenantId];
        foreach ($ids as $i => $sid) {
            $k = "sid_{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = $sid;
        }
        $in = implode(', ', $placeholders);

        return $this->fetchAll(
            "SELECT id, user_type, user_id, staff_id, endpoint, p256dh, auth
             FROM push_subscriptions
             WHERE tenant_id = :tenant_id
               AND (user_type = 'admin' OR (user_type = 'staff' AND staff_id IN ({$in})))
             ORDER BY updated_at DESC",
            $params,
        );
    }

    /**
     * Suscripciones de un cliente (acepta múltiples IDs relacionados por correo/teléfono).
     *
     * @param int|list<int> $clientIds
     * @return list<array<string, mixed>>
     */
    public function listForClients(int $tenantId, int|array $clientIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($clientIds) ? $clientIds : [$clientIds]))));
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = ['tenant_id' => $tenantId];
        foreach ($ids as $i => $cid) {
            $k = "cid_{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = $cid;
        }
        $in = implode(', ', $placeholders);

        return $this->fetchAll(
            "SELECT id, user_type, client_id, endpoint, p256dh, auth
             FROM push_subscriptions
             WHERE tenant_id = :tenant_id AND user_type = 'client' AND client_id IN ({$in})
             ORDER BY updated_at DESC",
            $params,
        );
    }
}
