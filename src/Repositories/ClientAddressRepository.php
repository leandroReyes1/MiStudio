<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Direcciones de entrega guardadas por cliente (compartidas por cuenta global MiStudio).
 */
final class ClientAddressRepository extends Repository
{
    private const COLUMNS = 'id, global_user_id, tenant_id, client_id, label, property_type, street, ext_number, '
        . 'int_number, neighborhood, cross_streets, city, state, postal_code, is_default, created_at, updated_at';

    /** @return list<array<string, mixed>> */
    public function listForOwner(int $tenantId, int $clientId, ?int $globalUserId): array
    {
        if ($globalUserId !== null && $globalUserId > 0) {
            $rows = $this->fetchAll(
                'SELECT ' . self::COLUMNS . ' FROM client_addresses
                 WHERE global_user_id = :gid OR (tenant_id = :tid AND client_id = :cid)
                 ORDER BY is_default DESC, id DESC
                 LIMIT 30',
                ['gid' => $globalUserId, 'tid' => $tenantId, 'cid' => $clientId],
            );
        } else {
            $rows = $this->fetchAll(
                'SELECT ' . self::COLUMNS . ' FROM client_addresses
                 WHERE tenant_id = :tid AND client_id = :cid
                 ORDER BY is_default DESC, id DESC
                 LIMIT 30',
                ['tid' => $tenantId, 'cid' => $clientId],
            );
        }

        return array_map($this->hydrate(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function findOwned(int $tenantId, int $clientId, ?int $globalUserId, int $id): ?array
    {
        if ($globalUserId !== null && $globalUserId > 0) {
            $row = $this->fetchOne(
                'SELECT ' . self::COLUMNS . ' FROM client_addresses
                 WHERE id = :id AND (global_user_id = :gid OR (tenant_id = :tid AND client_id = :cid))
                 LIMIT 1',
                ['id' => $id, 'gid' => $globalUserId, 'tid' => $tenantId, 'cid' => $clientId],
            );
        } else {
            $row = $this->fetchOne(
                'SELECT ' . self::COLUMNS . ' FROM client_addresses
                 WHERE id = :id AND tenant_id = :tid AND client_id = :cid
                 LIMIT 1',
                ['id' => $id, 'tid' => $tenantId, 'cid' => $clientId],
            );
        }

        return $row !== null ? $this->hydrate($row) : null;
    }

    /**
     * Busca si el cliente ya tiene exactamente la misma dirección guardada.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function findDuplicate(int $tenantId, int $clientId, ?int $globalUserId, array $data): ?array
    {
        $existing = $this->listForOwner($tenantId, $clientId, $globalUserId);
        $norm = static fn (mixed $v): string => mb_strtolower(trim((string) ($v ?? '')));

        foreach ($existing as $row) {
            if (
                $norm($row['property_type']) === $norm($data['property_type'] ?? 'casa')
                && $norm($row['street']) === $norm($data['street'] ?? '')
                && $norm($row['ext_number']) === $norm($data['ext_number'] ?? '')
                && $norm($row['int_number']) === $norm($data['int_number'] ?? '')
                && $norm($row['neighborhood']) === $norm($data['neighborhood'] ?? '')
                && $norm($row['city']) === $norm($data['city'] ?? '')
                && $norm($row['state']) === $norm($data['state'] ?? '')
                && $norm($row['postal_code']) === $norm($data['postal_code'] ?? '')
            ) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $tenantId, int $clientId, ?int $globalUserId, array $data): int
    {
        $isDefault = !empty($data['is_default']) ? 1 : 0;
        if ($isDefault === 1) {
            $this->clearDefaults($tenantId, $clientId, $globalUserId);
        }

        return $this->insertRow('client_addresses', $tenantId, [
            'global_user_id' => $globalUserId !== null && $globalUserId > 0 ? $globalUserId : null,
            'client_id'      => $clientId,
            'label'          => $data['label'] ?? null,
            'property_type'  => $data['property_type'],
            'street'         => $data['street'],
            'ext_number'     => $data['ext_number'],
            'int_number'     => $data['int_number'] ?? null,
            'neighborhood'   => $data['neighborhood'],
            'cross_streets'  => $data['cross_streets'] ?? null,
            'city'           => $data['city'],
            'state'          => $data['state'],
            'postal_code'    => $data['postal_code'],
            'is_default'     => $isDefault,
        ]);
    }

    public function setDefault(int $tenantId, int $clientId, ?int $globalUserId, int $id): void
    {
        $this->clearDefaults($tenantId, $clientId, $globalUserId);
        $this->run('UPDATE client_addresses SET is_default = 1 WHERE id = :id', ['id' => $id]);
    }

    public function delete(int $tenantId, int $clientId, ?int $globalUserId, int $id): bool
    {
        $row = $this->findOwned($tenantId, $clientId, $globalUserId, $id);
        if ($row === null) {
            return false;
        }

        $deleted = $this->run('DELETE FROM client_addresses WHERE id = :id', ['id' => $id])->rowCount() > 0;
        if ($deleted && $row['is_default']) {
            $remaining = $this->listForOwner($tenantId, $clientId, $globalUserId);
            if ($remaining !== []) {
                $this->setDefault($tenantId, $clientId, $globalUserId, (int) $remaining[0]['id']);
            }
        }

        return $deleted;
    }

    private function clearDefaults(int $tenantId, int $clientId, ?int $globalUserId): void
    {
        if ($globalUserId !== null && $globalUserId > 0) {
            $this->run(
                'UPDATE client_addresses SET is_default = 0 WHERE global_user_id = :gid OR (tenant_id = :tid AND client_id = :cid)',
                ['gid' => $globalUserId, 'tid' => $tenantId, 'cid' => $clientId],
            );
        } else {
            $this->run(
                'UPDATE client_addresses SET is_default = 0 WHERE tenant_id = :tid AND client_id = :cid',
                ['tid' => $tenantId, 'cid' => $clientId],
            );
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['global_user_id'] = $row['global_user_id'] !== null ? (int) $row['global_user_id'] : null;
        $row['tenant_id'] = (int) $row['tenant_id'];
        $row['client_id'] = (int) $row['client_id'];
        $row['is_default'] = (bool) ((int) ($row['is_default'] ?? 0));

        return $row;
    }
}
