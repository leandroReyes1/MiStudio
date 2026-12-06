<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Raíz del modelo multi-tenant.
 *
 * `tenants` es la única tabla sin columna tenant_id: su propio `id` ES el
 * tenant_id, por lo que el filtro equivalente es `WHERE id = :tenant_id`.
 * La búsqueda por slug es la única excepción permitida porque ocurre ANTES
 * de conocer el tenant (resolución del subdominio en el middleware).
 */
final class TenantRepository extends Repository
{
    private const COLUMNS = 'id, name, slug, owner_name, owner_email, owner_phone, external_owner_id, '
        . 'subscription_status, subscription_plan, subscription_renews_at, is_courtesy, has_seen_welcome, '
        . 'mp_user_id, mp_public_key, mp_connected_at, deposit_enabled, deposit_percent, '
        . 'tagline, staff_label, address, maps_url, primary_color, secondary_color, theme_mode, '
        . 'enable_products, enable_promotions, auto_confirm_appointments, chat_retention_days, logo_url, booking_notice, whatsapp_number, instagram_url, facebook_url, tiktok_url, x_url, threads_url, '
        . 'closed_until, closure_reason, created_at, updated_at';

    /** Campos que el negocio puede personalizar desde su panel. */
    public const BRANDING_FIELDS = [
        'name', 'tagline', 'staff_label', 'address', 'maps_url', 'primary_color', 'secondary_color', 'theme_mode',
        'enable_products', 'enable_promotions', 'auto_confirm_appointments', 'chat_retention_days',
        'deposit_enabled', 'deposit_percent', 'logo_url', 'booking_notice', 'whatsapp_number',
        'instagram_url', 'facebook_url', 'tiktok_url', 'x_url', 'threads_url',
    ];

    /** @return array<string, mixed>|null */
    public function findById(int $tenantId): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM tenants WHERE id = :tenant_id LIMIT 1',
            ['tenant_id' => $tenantId],
        );
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM tenants WHERE slug = :slug LIMIT 1',
            ['slug' => $slug],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByExternalOwnerId(string $externalOwnerId): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM tenants WHERE external_owner_id = :ext_id LIMIT 1',
            ['ext_id' => $externalOwnerId],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByOwnerEmail(string $email): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM tenants WHERE LOWER(owner_email) = LOWER(:email) ORDER BY id DESC LIMIT 1',
            ['email' => $email],
        );
    }

    public function setExternalOwnerId(int $tenantId, string $externalOwnerId): void
    {
        $this->run(
            'UPDATE tenants SET external_owner_id = :ext_id WHERE id = :tenant_id',
            ['ext_id' => $externalOwnerId, 'tenant_id' => $tenantId],
        );
    }

    /** @param array<string, mixed> $data */
    public function updateBranding(int $tenantId, array $data): void
    {
        $data = self::only($data, self::BRANDING_FIELDS);
        if ($data === []) {
            return;
        }

        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($data)));

        $this->run("UPDATE tenants SET {$sets} WHERE id = :tenant_id", $data + ['tenant_id' => $tenantId]);
    }

    /** Actualiza el estado de cierre temporal del local. */
    public function updateClosure(int $tenantId, ?string $closedUntil, ?string $reason): void
    {
        $this->run(
            'UPDATE tenants SET closed_until = :closed_until, closure_reason = :closure_reason WHERE id = :tenant_id',
            [
                'closed_until'   => $closedUntil,
                'closure_reason' => $reason,
                'tenant_id'      => $tenantId,
            ],
        );
    }

    /** Crea un nuevo negocio (onboarding pagado o cuenta de cortesía). @param array<string, mixed> $data */
    public function createTenant(array $data): int
    {
        $allowed = [
            'name', 'slug', 'owner_name', 'owner_email', 'owner_phone', 'external_owner_id',
            'subscription_status', 'subscription_plan', 'subscription_renews_at', 'subscription_expires_at', 'is_courtesy',
            'has_seen_welcome', 'tagline', 'staff_label', 'whatsapp_number',
        ];
        $filtered = self::only($data, $allowed);
        $cols = array_keys($filtered);
        $sql = sprintf(
            'INSERT INTO tenants (%s) VALUES (%s)',
            implode(', ', $cols),
            implode(', ', array_map(static fn (string $c): string => ':' . $c, $cols)),
        );
        $this->run($sql, $filtered);

        return (int) $this->db->lastInsertId();
    }

    public function markWelcomeSeen(int $tenantId): void
    {
        $this->run('UPDATE tenants SET has_seen_welcome = 1 WHERE id = :tenant_id', ['tenant_id' => $tenantId]);
    }

    public function updateOwnerEmail(int $tenantId, string $email): void
    {
        $this->run(
            'UPDATE tenants SET owner_email = :email WHERE id = :tenant_id',
            ['email' => strtolower(trim($email)), 'tenant_id' => $tenantId],
        );
    }

    public function updateSubscriptionStatus(
        int $tenantId,
        string $status,
        ?string $renewsAt = null,
        ?string $expiresAt = null,
        ?string $planSlug = null,
    ): void {
        $this->run(
            'UPDATE tenants
             SET subscription_status = :status,
                 subscription_renews_at = COALESCE(:renews_at, subscription_renews_at),
                 subscription_expires_at = COALESCE(:expires_at, subscription_expires_at),
                 subscription_plan = COALESCE(:plan_slug, subscription_plan)
             WHERE id = :tenant_id',
            [
                'status'     => $status,
                'renews_at'  => $renewsAt,
                'expires_at' => $expiresAt ?? $renewsAt,
                'plan_slug'  => $planSlug,
                'tenant_id'  => $tenantId,
            ],
        );
    }

    /** Credenciales OAuth encriptadas de Mercado Pago (solo uso interno en backend). @return array<string, mixed>|null */
    public function findMpCredentials(int $tenantId): ?array
    {
        return $this->fetchOne(
            'SELECT id, slug, name, mp_user_id, mp_public_key, mp_access_token_enc, mp_refresh_token_enc, mp_token_expires_at, mp_connected_at, deposit_enabled, deposit_percent
             FROM tenants WHERE id = :tenant_id LIMIT 1',
            ['tenant_id' => $tenantId],
        );
    }

    /** @param array<string, mixed> $data */
    public function saveMpOAuth(int $tenantId, array $data): void
    {
        $this->run(
            'UPDATE tenants
             SET mp_user_id = :mp_user_id,
                 mp_public_key = :mp_public_key,
                 mp_access_token_enc = :mp_access_token_enc,
                 mp_refresh_token_enc = :mp_refresh_token_enc,
                 mp_token_expires_at = :mp_token_expires_at,
                 mp_connected_at = NOW()
             WHERE id = :tenant_id',
            [
                'mp_user_id'           => $data['mp_user_id'] ?? null,
                'mp_public_key'        => $data['mp_public_key'] ?? null,
                'mp_access_token_enc'  => $data['mp_access_token_enc'] ?? null,
                'mp_refresh_token_enc' => $data['mp_refresh_token_enc'] ?? null,
                'mp_token_expires_at'  => $data['mp_token_expires_at'] ?? null,
                'tenant_id'            => $tenantId,
            ],
        );
    }

    public function disconnectMpOAuth(int $tenantId): void
    {
        $this->run(
            'UPDATE tenants
             SET mp_user_id = NULL,
                 mp_public_key = NULL,
                 mp_access_token_enc = NULL,
                 mp_refresh_token_enc = NULL,
                 mp_token_expires_at = NULL,
                 mp_connected_at = NULL,
                 deposit_enabled = 0
             WHERE id = :tenant_id',
            ['tenant_id' => $tenantId],
        );
    }
}
