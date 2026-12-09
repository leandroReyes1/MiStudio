<?php

declare(strict_types=1);

namespace App\Repositories;

final class ServiceRepository extends Repository
{
    private const COLUMNS = 'id, category, name, description, price, retouch_price, duration_minutes, buffer_minutes, is_active, created_at, updated_at';
    private const WRITABLE = ['category', 'name', 'description', 'price', 'retouch_price', 'duration_minutes', 'buffer_minutes', 'is_active'];

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId, bool $onlyActive = false): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM services WHERE tenant_id = :tenant_id'
            . ($onlyActive ? ' AND is_active = 1' : '')
            . ' ORDER BY category, name';

        return array_map($this->hydrate(...), $this->fetchAll($sql, ['tenant_id' => $tenantId]));
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM services WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, array $data): int
    {
        return $this->insertRow('services', $tenantId, self::only($data, self::WRITABLE));
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, array $data): void
    {
        $this->updateRow('services', $tenantId, $id, self::only($data, self::WRITABLE));
    }

    public function delete(int $tenantId, int $id): bool
    {
        return $this->deleteRow('services', $tenantId, $id) > 0;
    }

    public function hasAppointments(int $tenantId, int $id): bool
    {
        return $this->fetchOne(
            'SELECT 1 AS found FROM appointments WHERE tenant_id = :tenant_id AND service_id = :service_id LIMIT 1',
            ['tenant_id' => $tenantId, 'service_id' => $id],
        ) !== null;
    }

    /** @return list<array{id: int, name: string, services_count: int}> */
    public function categories(int $tenantId): array
    {
        $rows = $this->fetchAll(
            'SELECT c.id, c.name, COUNT(s.id) AS services_count
             FROM service_categories c
             LEFT JOIN services s ON s.tenant_id = c.tenant_id AND s.category = c.name
             WHERE c.tenant_id = :tenant_id
             GROUP BY c.id, c.name
             ORDER BY c.name ASC',
            ['tenant_id' => $tenantId],
        );

        return array_map(static fn (array $r): array => [
            'id'             => (int) $r['id'],
            'name'           => (string) $r['name'],
            'services_count' => (int) $r['services_count'],
        ], $rows);
    }

    /** @return array{id: int, name: string}|null */
    public function findCategoryById(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT id, name FROM service_categories WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }

    /** @return array{id: int, name: string}|null */
    public function findCategoryByName(int $tenantId, string $name): ?array
    {
        $row = $this->fetchOne(
            'SELECT id, name FROM service_categories WHERE tenant_id = :tenant_id AND LOWER(name) = LOWER(:name) LIMIT 1',
            ['tenant_id' => $tenantId, 'name' => $name],
        );

        return $row === null ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }

    public function ensureCategory(int $tenantId, string $name): void
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return;
        }
        $this->run(
            'INSERT IGNORE INTO service_categories (tenant_id, name) VALUES (:tenant_id, :name)',
            ['tenant_id' => $tenantId, 'name' => $trimmed],
        );
    }

    public function createCategory(int $tenantId, string $name): int
    {
        return $this->insertRow('service_categories', $tenantId, ['name' => $name]);
    }

    public function countServicesInCategory(int $tenantId, string $name): int
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS cnt FROM services WHERE tenant_id = :tenant_id AND category = :category',
            ['tenant_id' => $tenantId, 'category' => $name],
        );

        return (int) ($row['cnt'] ?? 0);
    }

    public function deleteCategory(int $tenantId, int $id): bool
    {
        return $this->deleteRow('service_categories', $tenantId, $id) > 0;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['price'] = (float) $row['price'];
        $row['retouch_price'] = ($row['retouch_price'] !== null && $row['retouch_price'] !== '')
            ? (float) $row['retouch_price']
            : null;
        $row['duration_minutes'] = (int) $row['duration_minutes'];
        $row['buffer_minutes'] = (int) $row['buffer_minutes'];
        $row['is_active'] = (bool) $row['is_active'];

        return $row;
    }
}
