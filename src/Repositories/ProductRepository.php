<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Catálogo opcional de productos en venta por negocio.
 */
final class ProductRepository extends Repository
{
    private const COLUMNS = 'id, name, description, price, image_url, is_active, sort_order, created_at, updated_at';
    private const WRITABLE = ['name', 'description', 'price', 'image_url', 'is_active', 'sort_order'];

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId, bool $onlyActive = false): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM products WHERE tenant_id = :tenant_id'
            . ($onlyActive ? ' AND is_active = 1' : '')
            . ' ORDER BY sort_order ASC, id DESC';

        return array_map($this->hydrate(...), $this->fetchAll($sql, ['tenant_id' => $tenantId]));
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM products WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, array $data): int
    {
        return $this->insertRow('products', $tenantId, self::only($data, self::WRITABLE));
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, array $data): void
    {
        $this->updateRow('products', $tenantId, $id, self::only($data, self::WRITABLE));
    }

    public function delete(int $tenantId, int $id): bool
    {
        return $this->deleteRow('products', $tenantId, $id) > 0;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['price'] = (float) $row['price'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['sort_order'] = (int) $row['sort_order'];

        return $row;
    }
}
