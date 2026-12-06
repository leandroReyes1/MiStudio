<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * Repositorio para la galería y carrusel de fotos de trabajos por negocio.
 */
final class GalleryRepository extends Repository
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listByTenant(int $tenantId): array
    {
        return $this->fetchAll(
            'SELECT id, tenant_id, image_url, title, sort_order, created_at
             FROM tenant_gallery
             WHERE tenant_id = :tenant_id
             ORDER BY sort_order ASC, id ASC',
            ['tenant_id' => $tenantId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $tenantId, int $id): ?array
    {
        return $this->fetchOne(
            'SELECT id, tenant_id, image_url, title, sort_order, created_at
             FROM tenant_gallery
             WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function create(int $tenantId, string $imageUrl, ?string $title, int $sortOrder): array
    {
        $id = $this->insertRow('tenant_gallery', $tenantId, [
            'image_url'  => $imageUrl,
            'title'      => $title !== null && trim($title) !== '' ? trim($title) : null,
            'sort_order' => $sortOrder,
        ]);

        return $this->find($tenantId, $id) ?? [
            'id'         => $id,
            'tenant_id'  => $tenantId,
            'image_url'  => $imageUrl,
            'title'      => $title,
            'sort_order' => $sortOrder,
        ];
    }

    public function delete(int $tenantId, int $id): bool
    {
        return $this->run(
            'DELETE FROM tenant_gallery WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id]
        )->rowCount() > 0;
    }

    public function nextOrder(int $tenantId): int
    {
        $row = $this->fetchOne(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_order
             FROM tenant_gallery
             WHERE tenant_id = :tenant_id',
            ['tenant_id' => $tenantId]
        );

        return (int) ($row['next_order'] ?? 1);
    }

    /**
     * Reordena los elementos según la lista ordenada de IDs.
     *
     * @param list<int> $orderedIds
     */
    public function reorder(int $tenantId, array $orderedIds): void
    {
        $sql = 'UPDATE tenant_gallery SET sort_order = :sort_order WHERE tenant_id = :tenant_id AND id = :id';
        $stmt = $this->db->prepare($sql);

        foreach ($orderedIds as $index => $id) {
            $stmt->execute([
                ':sort_order' => $index + 1,
                ':tenant_id'  => $tenantId,
                ':id'         => (int) $id,
            ]);
        }
    }
}
