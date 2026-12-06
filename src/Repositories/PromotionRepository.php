<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Promociones / anuncios del estudio (foto, video o link de YouTube/redes).
 */
final class PromotionRepository extends Repository
{
    private const COLUMNS = 'id, title, description, media_type, media_url, link_url, is_active, sort_order, created_at, updated_at';
    private const WRITABLE = ['title', 'description', 'media_type', 'media_url', 'link_url', 'is_active', 'sort_order'];

    /** @return list<array<string, mixed>> */
    public function all(int $tenantId, bool $onlyActive = false): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM promotions WHERE tenant_id = :tenant_id'
            . ($onlyActive ? ' AND is_active = 1' : '')
            . ' ORDER BY sort_order ASC, id DESC';

        return array_map($this->hydrate(...), $this->fetchAll($sql, ['tenant_id' => $tenantId]));
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM promotions WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, array $data): int
    {
        return $this->insertRow('promotions', $tenantId, self::only($data, self::WRITABLE));
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, array $data): void
    {
        $this->updateRow('promotions', $tenantId, $id, self::only($data, self::WRITABLE));
    }

    public function delete(int $tenantId, int $id): bool
    {
        return $this->deleteRow('promotions', $tenantId, $id) > 0;
    }

    public function nextOrder(int $tenantId): int
    {
        $row = $this->fetchOne(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_order FROM promotions WHERE tenant_id = :tenant_id',
            ['tenant_id' => $tenantId],
        );

        return (int) ($row['next_order'] ?? 1);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['sort_order'] = (int) $row['sort_order'];

        return $row;
    }
}
