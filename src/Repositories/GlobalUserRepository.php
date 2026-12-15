<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Identidad global de clientes en MiStudio: 1 sola cuenta para todos los negocios.
 */
final class GlobalUserRepository extends Repository
{
    private const COLUMNS = 'id, name, phone, email, email_verified_at, avatar_url, password_hash, google_id, google_sub, external_user_id, password_reset_code_hash, password_reset_expires_at, created_at, updated_at';

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->fetchOne('SELECT ' . self::COLUMNS . ' FROM global_users WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM global_users WHERE email = :email LIMIT 1',
            ['email' => strtolower(trim($email))],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByPhone(string $phone): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM global_users WHERE phone = :phone LIMIT 1',
            ['phone' => $phone],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByGoogle(string $googleId): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM global_users WHERE google_sub = :sub OR google_id = :google_id LIMIT 1',
            ['sub' => $googleId, 'google_id' => $googleId],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByGoogleSub(string $googleSub): ?array
    {
        return $this->findByGoogle($googleSub);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $filtered = self::only($data, ['name', 'phone', 'email', 'email_verified_at', 'avatar_url', 'password_hash', 'google_id', 'google_sub', 'external_user_id']);
        $cols = array_keys($filtered);
        $sql = sprintf(
            'INSERT INTO global_users (%s) VALUES (%s)',
            implode(', ', $cols),
            implode(', ', array_map(static fn (string $c): string => ':' . $c, $cols)),
        );
        $this->run($sql, $filtered);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $filtered = self::only($data, ['name', 'phone', 'email', 'email_verified_at', 'avatar_url', 'password_hash', 'google_id', 'google_sub', 'external_user_id']);
        if ($filtered === []) {
            return;
        }
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($filtered)));
        $this->run("UPDATE global_users SET {$sets} WHERE id = :id", $filtered + ['id' => $id]);
    }

    public function setResetCode(int $id, ?string $codeHash, ?string $expiresAt): void
    {
        $this->run(
            'UPDATE global_users SET password_reset_code_hash = :hash, password_reset_expires_at = :exp WHERE id = :id',
            ['hash' => $codeHash, 'exp' => $expiresAt, 'id' => $id],
        );
    }

    /**
     * Lista todos los estudios donde este usuario global ya tiene ficha vinculada ("Mis estudios").
     *
     * @return list<array<string, mixed>>
     */
    public function listStudios(int $globalUserId): array
    {
        $rows = $this->fetchAll(
            "SELECT t.id AS tenant_id, t.slug, t.name, t.logo_url, t.tagline,
                    (SELECT COUNT(*) FROM appointments a WHERE a.tenant_id = t.id AND a.client_id = c.id) AS appointments_count,
                    c.updated_at AS last_interaction
             FROM clients c
             INNER JOIN tenants t ON t.id = c.tenant_id
             WHERE c.global_user_id = :global_user_id
               AND t.subscription_status IN ('active', 'courtesy')
               AND (t.subscription_expires_at IS NULL OR NOW() <= DATE_ADD(t.subscription_expires_at, INTERVAL 3 DAY))
             ORDER BY c.updated_at DESC, t.name ASC",
            ['global_user_id' => $globalUserId],
        );

        return array_map(static fn (array $r): array => [
            'tenant_id'          => (int) $r['tenant_id'],
            'slug'               => (string) $r['slug'],
            'name'               => (string) $r['name'],
            'logo_url'           => $r['logo_url'],
            'tagline'            => $r['tagline'],
            'appointments_count' => (int) $r['appointments_count'],
        ], $rows);
    }
}
