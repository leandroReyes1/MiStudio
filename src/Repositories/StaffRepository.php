<?php

declare(strict_types=1);

namespace App\Repositories;

final class StaffRepository extends Repository
{
    public const ALL_STAFF_PERMISSIONS = [
        'agenda',
        'clients',
        'messages',
        'orders',
        'services',
        'products',
        'promotions',
        'gallery',
        'closure',
        'reviews',
    ];

    public const DEFAULT_STAFF_PERMISSIONS = ['agenda', 'clients', 'messages', 'orders'];

    private const COLUMNS = 'id, tenant_id, name, specialty, avatar_url, phone, instagram_url, facebook_url, tiktok_url, x_url, threads_url, commission_rate, is_active, use_business_schedule, auth_user_id, auth_email, auth_active, auth_permissions, created_at, updated_at';
    private const WRITABLE = ['name', 'specialty', 'avatar_url', 'phone', 'instagram_url', 'facebook_url', 'tiktok_url', 'x_url', 'threads_url', 'commission_rate', 'is_active', 'use_business_schedule', 'auth_user_id', 'auth_email', 'auth_active', 'auth_permissions'];

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId, bool $onlyActive = false): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM staff WHERE tenant_id = :tenant_id'
            . ($onlyActive ? ' AND is_active = 1' : '')
            . ' ORDER BY name';

        return array_map($this->hydrate(...), $this->fetchAll($sql, ['tenant_id' => $tenantId]));
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM staff WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Bloquea la fila del especialista hasta el fin de la transacción.
     * Serializa las reservas concurrentes del MISMO especialista (anti doble-reserva).
     *
     * @return array<string, mixed>|null
     */
    public function lockForBooking(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM staff WHERE tenant_id = :tenant_id AND id = :id FOR UPDATE',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findByAuthUserId(string $authUserId): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM staff WHERE auth_user_id = :auth_user_id LIMIT 1',
            ['auth_user_id' => $authUserId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findByAuthEmail(string $email): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM staff WHERE LOWER(auth_email) = LOWER(:email) ORDER BY id DESC LIMIT 1',
            ['email' => $email],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, array $data): int
    {
        if (isset($data['auth_permissions']) && is_array($data['auth_permissions'])) {
            $data['auth_permissions'] = json_encode(self::normalizePermissions($data['auth_permissions']), JSON_UNESCAPED_UNICODE);
        }

        return $this->insertRow('staff', $tenantId, self::only($data, self::WRITABLE));
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, array $data): void
    {
        if (isset($data['auth_permissions']) && is_array($data['auth_permissions'])) {
            $data['auth_permissions'] = json_encode(self::normalizePermissions($data['auth_permissions']), JSON_UNESCAPED_UNICODE);
        }

        $this->updateRow('staff', $tenantId, $id, self::only($data, self::WRITABLE));
    }

    /**
     * Filtra y ordena permisos válidos para personal `staff`.
     *
     * @param list<mixed> $raw
     * @return list<string>
     */
    public static function normalizePermissions(array $raw): array
    {
        $clean = [];
        foreach ($raw as $item) {
            $key = strtolower(trim((string) $item));
            if (in_array($key, self::ALL_STAFF_PERMISSIONS, true) && !in_array($key, $clean, true)) {
                $clean[] = $key;
            }
        }

        return $clean;
    }

    public function delete(int $tenantId, int $id): bool
    {
        return $this->deleteRow('staff', $tenantId, $id) > 0;
    }

    public function hasAppointments(int $tenantId, int $id): bool
    {
        return $this->fetchOne(
            'SELECT 1 AS found FROM appointments WHERE tenant_id = :tenant_id AND staff_id = :staff_id LIMIT 1',
            ['tenant_id' => $tenantId, 'staff_id' => $id],
        ) !== null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        if (isset($row['tenant_id'])) {
            $row['tenant_id'] = (int) $row['tenant_id'];
        }
        $row['commission_rate'] = (float) $row['commission_rate'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['use_business_schedule'] = (bool) ($row['use_business_schedule'] ?? false);
        $row['auth_active'] = (bool) ($row['auth_active'] ?? false);
        $decodedPerms = is_string($row['auth_permissions'] ?? null)
            ? json_decode($row['auth_permissions'], true)
            : ($row['auth_permissions'] ?? null);
        $row['auth_permissions'] = is_array($decodedPerms)
            ? self::normalizePermissions($decodedPerms)
            : (!empty($row['auth_user_id']) ? self::DEFAULT_STAFF_PERMISSIONS : []);

        return $row;
    }
}
