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
        . 'subscription_status, subscription_plan, subscription_renews_at, subscription_expires_at, trial_reminder_sent_at, is_courtesy, has_seen_welcome, '
        . 'mp_user_id, mp_public_key, mp_connected_at, deposit_enabled, deposit_percent, '
        . 'accept_online_card, accept_cash, accept_transfer, transfer_bank, transfer_clabe, transfer_holder, '
        . 'tagline, staff_label, address, maps_url, primary_color, secondary_color, theme_mode, '
        . 'enable_products, products_pickup_enabled, products_delivery_enabled, store_cash_pickup_enabled, store_cash_delivery_enabled, enable_promotions, enable_reviews, enable_retouch, retouch_payment_days_before, auto_confirm_appointments, schedule_slot_mode, chat_retention_days, logo_url, booking_notice, whatsapp_number, instagram_url, facebook_url, tiktok_url, x_url, threads_url, '
        . 'closed_until, closure_reason, created_at, updated_at';

    /** Campos que el negocio puede personalizar desde su panel. */
    public const BRANDING_FIELDS = [
        'name', 'owner_name', 'owner_phone', 'tagline', 'staff_label', 'address', 'maps_url', 'primary_color', 'secondary_color', 'theme_mode',
        'enable_products', 'products_pickup_enabled', 'products_delivery_enabled', 'store_cash_pickup_enabled', 'store_cash_delivery_enabled', 'enable_promotions', 'enable_reviews', 'enable_retouch', 'retouch_payment_days_before', 'auto_confirm_appointments', 'schedule_slot_mode', 'chat_retention_days',
        'deposit_enabled', 'deposit_percent', 'accept_online_card', 'accept_cash', 'accept_transfer',
        'transfer_bank', 'transfer_clabe', 'transfer_holder', 'logo_url', 'booking_notice', 'whatsapp_number',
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

    /** @return array<string, mixed>|null */
    public function findByOwnerPhone(string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        return $this->fetchOne(
            "SELECT " . self::COLUMNS . " FROM tenants
             WHERE REPLACE(REPLACE(REPLACE(COALESCE(owner_phone, ''), ' ', ''), '-', ''), '+', '') = :phone
             ORDER BY id DESC LIMIT 1",
            ['phone' => $digits],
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

    /** Listado completo de estudios con métricas de suscripción para MiStudio Control (SuperAdmin). @return list<array<string, mixed>> */
    public function allForSuperAdmin(): array
    {
        return $this->fetchAll(
            "SELECT
                t.id, t.name, t.slug, t.owner_name, t.owner_email, t.owner_phone, t.whatsapp_number,
                t.external_owner_id, t.subscription_status, t.subscription_plan,
                t.subscription_renews_at, t.subscription_expires_at, t.is_courtesy,
                t.mp_user_id, t.mp_connected_at, t.created_at, t.updated_at,
                (
                    SELECT o.mp_preapproval_id
                    FROM onboarding_registrations o
                    WHERE o.tenant_id = t.id AND o.mp_preapproval_id IS NOT NULL AND o.mp_preapproval_id <> ''
                    ORDER BY o.id DESC
                    LIMIT 1
                ) AS mp_preapproval_id,
                (
                    SELECT o.payment_method
                    FROM onboarding_registrations o
                    WHERE o.tenant_id = t.id AND o.payment_method IS NOT NULL
                    ORDER BY o.id DESC
                    LIMIT 1
                ) AS last_payment_method,
                (
                    SELECT COALESCE(SUM(p.amount), 0)
                    FROM payment_transactions p
                    WHERE p.kind = 'subscription'
                      AND p.status IN ('approved', 'authorized')
                      AND (
                          p.tenant_id = t.id
                          OR p.reference_id IN (SELECT o2.id FROM onboarding_registrations o2 WHERE o2.tenant_id = t.id)
                      )
                ) AS total_paid,
                (
                    SELECT COUNT(*)
                    FROM payment_transactions p
                    WHERE p.kind = 'subscription'
                      AND (
                          p.tenant_id = t.id
                          OR p.reference_id IN (SELECT o3.id FROM onboarding_registrations o3 WHERE o3.tenant_id = t.id)
                      )
                ) AS payments_count,
                (
                    SELECT COUNT(*)
                    FROM appointments a
                    WHERE a.tenant_id = t.id
                ) AS appointments_count
             FROM tenants t
             ORDER BY t.id DESC",
        );
    }

    /** Último preapproval_id recurrente de Mercado Pago asociado a un negocio (si pagó con tarjeta). */
    public function findLatestPreapprovalId(int $tenantId): ?string
    {
        $row = $this->fetchOne(
            "SELECT mp_preapproval_id
             FROM onboarding_registrations
             WHERE tenant_id = :tid AND mp_preapproval_id IS NOT NULL AND mp_preapproval_id <> ''
             ORDER BY id DESC
             LIMIT 1",
            ['tid' => $tenantId],
        );
        if ($row !== null && !empty($row['mp_preapproval_id'])) {
            return (string) $row['mp_preapproval_id'];
        }

        $pay = $this->fetchOne(
            "SELECT mp_preapproval_id
             FROM payment_transactions
             WHERE kind = 'subscription' AND tenant_id = :tid AND mp_preapproval_id IS NOT NULL AND mp_preapproval_id <> ''
             ORDER BY id DESC
             LIMIT 1",
            ['tid' => $tenantId],
        );

        return ($pay !== null && !empty($pay['mp_preapproval_id'])) ? (string) $pay['mp_preapproval_id'] : null;
    }

    public function updateIsCourtesy(int $tenantId, bool $isCourtesy): void
    {
        $this->run(
            'UPDATE tenants SET is_courtesy = :is_courtesy WHERE id = :tenant_id',
            ['is_courtesy' => $isCourtesy ? 1 : 0, 'tenant_id' => $tenantId],
        );
    }

    /**
     * Actualiza datos básicos del estudio/dueño desde MiStudio Control (acción Editar).
     *
     * @param array<string, mixed> $data
     */
    public function updateSuperAdminProfile(int $tenantId, array $data): void
    {
        $sets = [];
        $params = ['tenant_id' => $tenantId];
        $allowed = ['name', 'owner_name', 'owner_email', 'owner_phone', 'whatsapp_number'];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $data[$col];
            }
        }
        if ($sets === []) {
            return;
        }
        $this->run('UPDATE tenants SET ' . implode(', ', $sets) . ' WHERE id = :tenant_id', $params);
    }

    public function setMpDisconnectOtp(int $tenantId, ?string $hash, ?string $expiresAt): void
    {
        $this->run(
            'UPDATE tenants SET mp_disconnect_otp_hash = :hash, mp_disconnect_otp_expires_at = :exp WHERE id = :tenant_id',
            ['hash' => $hash, 'exp' => $expiresAt, 'tenant_id' => $tenantId],
        );
    }

    /** @return array{mp_disconnect_otp_hash: string|null, mp_disconnect_otp_expires_at: string|null}|null */
    public function getMpDisconnectOtp(int $tenantId): ?array
    {
        return $this->fetchOne(
            'SELECT mp_disconnect_otp_hash, mp_disconnect_otp_expires_at FROM tenants WHERE id = :tenant_id LIMIT 1',
            ['tenant_id' => $tenantId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function listPaymentMethods(int $tenantId): array
    {
        try {
            return $this->fetchAll(
                'SELECT id, tenant_id, method_type, label, account_hint, is_primary, created_at
                 FROM tenant_payment_methods
                 WHERE tenant_id = :tid
                 ORDER BY is_primary DESC, id ASC',
                ['tid' => $tenantId],
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function addPaymentMethod(int $tenantId, string $methodType, string $label, ?string $accountHint, bool $isPrimary): int
    {
        if ($isPrimary) {
            $this->run('UPDATE tenant_payment_methods SET is_primary = 0 WHERE tenant_id = :tid', ['tid' => $tenantId]);
        }
        $this->run(
            'INSERT INTO tenant_payment_methods (tenant_id, method_type, label, account_hint, is_primary)
             VALUES (:tid, :type, :label, :hint, :primary)',
            [
                'tid'     => $tenantId,
                'type'    => $methodType,
                'label'   => $label,
                'hint'    => $accountHint !== '' ? $accountHint : null,
                'primary' => $isPrimary ? 1 : 0,
            ],
        );

        return (int) $this->pdo->lastInsertId();
    }

    public function setPrimaryPaymentMethod(int $tenantId, int $methodId): void
    {
        $this->run('UPDATE tenant_payment_methods SET is_primary = 0 WHERE tenant_id = :tid', ['tid' => $tenantId]);
        $this->run(
            'UPDATE tenant_payment_methods SET is_primary = 1 WHERE tenant_id = :tid AND id = :id',
            ['tid' => $tenantId, 'id' => $methodId],
        );
    }

    public function deletePaymentMethod(int $tenantId, int $methodId): void
    {
        $this->run(
            'DELETE FROM tenant_payment_methods WHERE tenant_id = :tid AND id = :id',
            ['tid' => $tenantId, 'id' => $methodId],
        );
    }

    public function deleteById(int $tenantId): void
    {
        // `appointments` tiene ON DELETE RESTRICT para proteger historial, así que se limpia explícitamente al eliminar el estudio.
        $this->run('DELETE FROM appointments WHERE tenant_id = :tid', ['tid' => $tenantId]);
        $this->run('DELETE FROM tenants WHERE id = :tid', ['tid' => $tenantId]);
    }

    /** Último método de pago registrado en onboarding o transacciones para este estudio. */
    public function findLatestPaymentMethodType(int $tenantId): ?string
    {
        $row = $this->fetchOne(
            'SELECT payment_method FROM onboarding_registrations WHERE tenant_id = :tid AND payment_method IS NOT NULL ORDER BY id DESC LIMIT 1',
            ['tid' => $tenantId],
        );
        if ($row !== null && !empty($row['payment_method'])) {
            return (string) $row['payment_method'];
        }
        $pay = $this->fetchOne(
            "SELECT payment_method FROM payment_transactions WHERE kind = 'subscription' AND tenant_id = :tid AND payment_method IS NOT NULL ORDER BY id DESC LIMIT 1",
            ['tid' => $tenantId],
        );

        return ($pay !== null && !empty($pay['payment_method'])) ? (string) $pay['payment_method'] : null;
    }

    public function updateSuspensionReason(int $tenantId, ?string $reason): void
    {
        try {
            $clean = $reason !== null ? trim($reason) : '';
            $this->run(
                'UPDATE tenants SET suspension_reason = :reason WHERE id = :tenant_id',
                ['reason' => $clean !== '' ? mb_substr($clean, 0, 255) : null, 'tenant_id' => $tenantId],
            );
        } catch (\Throwable) {
            // Si aún no se ejecuta 2026_12_suspension_reason.sql
        }
    }

    public function getSuspensionReason(int $tenantId): ?string
    {
        try {
            $row = $this->fetchOne(
                'SELECT suspension_reason FROM tenants WHERE id = :tenant_id LIMIT 1',
                ['tenant_id' => $tenantId],
            );
            $val = isset($row['suspension_reason']) ? trim((string) $row['suspension_reason']) : '';

            return $val !== '' ? $val : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function markTrialReminderSent(int $tenantId): void
    {
        $this->run(
            'UPDATE tenants SET trial_reminder_sent_at = NOW() WHERE id = :tenant_id',
            ['tenant_id' => $tenantId],
        );
    }

    public function clearTrialReminder(int $tenantId): void
    {
        $this->run(
            'UPDATE tenants SET trial_reminder_sent_at = NULL WHERE id = :tenant_id',
            ['tenant_id' => $tenantId],
        );
    }

    public function clearRenewalReminders(int $tenantId): void
    {
        try {
            $this->run(
                'UPDATE tenants
                 SET renewal_notice_5d_sent_at = NULL,
                     renewal_notice_1d_sent_at = NULL,
                     renewal_notice_0d_sent_at = NULL
                 WHERE id = :tenant_id',
                ['tenant_id' => $tenantId],
            );
        } catch (\Throwable) {
            // Si aún no se ejecuta la migración 2026_12_renewal_reminders.sql, no interrumpir la activación.
        }
    }

    /**
     * Marca como enviado uno de los avisos escalonados por correo ('5d' | '3d' | '1d').
     */
    public function markRenewalReminderSent(int $tenantId, string $stage): void
    {
        $col = match ($stage) {
            '5d' => 'renewal_notice_5d_sent_at',
            '3d', '0d' => 'renewal_notice_0d_sent_at',
            '1d' => 'renewal_notice_1d_sent_at',
            default => null,
        };
        if ($col === null) {
            return;
        }
        $this->run("UPDATE tenants SET {$col} = NOW() WHERE id = :tenant_id", ['tenant_id' => $tenantId]);
    }

    /**
     * Estudios en prueba gratuita (ambos métodos) o en Pago único cuyo corte/fin de prueba
     * está dentro de los próximos 5 días, para enviar correos escalonados a 5d, 3d y 1d.
     *
     * @return list<array<string, mixed>>
     */
    public function listOneTimeExpiringTenants(): array
    {
        return $this->fetchAll(
            "SELECT t.id, t.name, t.slug, t.owner_name, t.owner_email,
                    t.subscription_status, t.subscription_plan, t.subscription_expires_at, t.is_courtesy,
                    t.renewal_notice_5d_sent_at, t.renewal_notice_1d_sent_at, t.renewal_notice_0d_sent_at
             FROM tenants t
             WHERE t.subscription_status IN ('active', 'courtesy')
               AND t.subscription_expires_at IS NOT NULL
               AND t.subscription_expires_at >= NOW()
               AND t.subscription_expires_at <= DATE_ADD(NOW(), INTERVAL 5 DAY)
               AND t.owner_email IS NOT NULL
               AND t.owner_email <> ''
               AND (
                   t.subscription_status = 'courtesy'
                   OR t.is_courtesy = 1
                   OR NOT EXISTS (
                       SELECT 1
                       FROM onboarding_registrations o
                       WHERE o.tenant_id = t.id
                         AND o.mp_preapproval_id IS NOT NULL
                         AND o.mp_preapproval_id <> ''
                         AND (o.payment_method IS NULL OR o.payment_method NOT IN ('card_one_time', 'card_sandbox_payment', 'spei'))
                   )
                   OR EXISTS (
                       SELECT 1
                       FROM onboarding_registrations o2
                       WHERE o2.tenant_id = t.id
                         AND o2.payment_method = 'mp_recurring_checkout'
                         AND NOT EXISTS (
                             SELECT 1 FROM payment_transactions pt
                             WHERE pt.kind = 'subscription' AND pt.tenant_id = t.id AND pt.status = 'approved'
                         )
                   )
               )
             ORDER BY t.subscription_expires_at ASC",
        );
    }

    /**
     * Estudios pagados (tanto Automático como Pago único) cuya fecha de corte ya superó los N días de gracia
     * sin renovarse, listos para pasar a estado `suspended` automáticamente.
     *
     * @return list<array<string, mixed>>
     */
    public function listOverduePastGrace(int $graceDays = 5): array
    {
        $days = max(1, min(30, $graceDays));

        return $this->fetchAll(
            "SELECT " . self::COLUMNS . "
             FROM tenants
             WHERE is_courtesy = 0
               AND subscription_status IN ('active', 'past_due')
               AND subscription_expires_at IS NOT NULL
               AND NOW() > DATE_ADD(subscription_expires_at, INTERVAL :days DAY)
             ORDER BY subscription_expires_at ASC",
            ['days' => $days],
        );
    }

    /**
     * Estudios en prueba gratuita / cortesía cuyo periodo de prueba + 1 día de gracia para pagar ya venció.
     *
     * @return list<array<string, mixed>>
     */
    public function listOverdueTrialsPastGrace(int $graceDays = 1): array
    {
        $days = max(1, min(14, $graceDays));

        return $this->fetchAll(
            "SELECT " . self::COLUMNS . "
             FROM tenants
             WHERE (subscription_status = 'courtesy' OR is_courtesy = 1)
               AND subscription_status NOT IN ('suspended', 'cancelled')
               AND subscription_expires_at IS NOT NULL
               AND NOW() > DATE_ADD(subscription_expires_at, INTERVAL :days DAY)
             ORDER BY subscription_expires_at ASC",
            ['days' => $days],
        );
    }

    /**
     * Estudios en cortesía/prueba cuyo vencimiento está dentro de los próximos N días y aún no reciben aviso por correo.
     *
     * @return list<array<string, mixed>>
     */
    public function listExpiringCourtesyTrials(int $withinDays = 3): array
    {
        $days = max(1, min(14, $withinDays));

        return $this->fetchAll(
            "SELECT " . self::COLUMNS . "
             FROM tenants
             WHERE (subscription_status = 'courtesy' OR is_courtesy = 1)
               AND subscription_expires_at IS NOT NULL
               AND subscription_expires_at >= NOW()
               AND subscription_expires_at <= DATE_ADD(NOW(), INTERVAL :days DAY)
               AND trial_reminder_sent_at IS NULL
               AND owner_email IS NOT NULL
               AND owner_email <> ''
             ORDER BY subscription_expires_at ASC",
            ['days' => $days],
        );
    }

    /**
     * Estudios públicos activos para sitemap.xml.
     *
     * @return list<array{slug: string, updated_at: string|null}>
     */
    public function listPublicForSitemap(): array
    {
        $rows = $this->fetchAll(
            "SELECT slug, updated_at
             FROM tenants
             WHERE slug <> ''
               AND (
                   is_courtesy = 1
                   OR subscription_status IN ('active', 'trial')
               )
             ORDER BY id ASC
             LIMIT 1000",
        );

        return array_map(static fn (array $r): array => [
            'slug'       => (string) $r['slug'],
            'updated_at' => isset($r['updated_at']) ? (string) $r['updated_at'] : null,
        ], $rows);
    }
}
