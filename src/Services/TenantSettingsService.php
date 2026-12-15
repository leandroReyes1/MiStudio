<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\StaffRepository;
use App\Repositories\TenantRepository;
use App\Repositories\TenantScheduleRepository;
use App\Support\BookingPolicy;
use App\Support\ScheduleValidator;
use App\Support\Transaction;
use App\Support\Validator;
use DateTimeImmutable;

/** Identidad visual, horarios generales y cierre temporal de cada negocio. */
final class TenantSettingsService
{
    /** Opciones válidas de vigencia (en días) para los mensajes temporales del chat. */
    public const CHAT_RETENTION_OPTIONS = [3, 7, 15, 30];

    /** Redes sociales: campo => URL de perfil a partir del @usuario. */
    public const SOCIAL_PROFILES = [
        'instagram_url' => 'https://instagram.com/%s',
        'facebook_url'  => 'https://facebook.com/%s',
        'tiktok_url'    => 'https://www.tiktok.com/@%s',
        'x_url'         => 'https://x.com/%s',
        'threads_url'   => 'https://www.threads.net/@%s',
    ];

    public function __construct(
        private readonly TenantRepository $tenants,
        private readonly TenantScheduleRepository $schedules,
        private readonly StaffRepository $staff,
        private readonly MailerService $mailer,
        private readonly Transaction $transaction,
        private readonly BookingPolicy $policy,
    ) {
    }

    /**
     * Lo que el portal público necesita para pintarse (sin datos internos).
     *
     * @param array<string, mixed> $tenant fila resuelta por el middleware
     * @return array<string, mixed>
     */
    public function publicConfig(array $tenant): array
    {
        return [
            'name'               => $tenant['name'],
            'slug'               => $tenant['slug'],
            'tagline'            => $tenant['tagline'],
            'staff_label'        => $tenant['staff_label'],
            'address'            => $tenant['address'],
            'maps_url'           => $tenant['maps_url'],
            'maps_embed_url'     => self::resolveMapEmbedUrl(
                isset($tenant['maps_url']) ? (string) $tenant['maps_url'] : null,
                isset($tenant['address']) ? (string) $tenant['address'] : null,
            ),
            'primary_color'      => $tenant['primary_color'],
            'secondary_color'    => $tenant['secondary_color'],
            'theme_mode'         => ($tenant['theme_mode'] ?? 'light') === 'dark' ? 'dark' : 'light',
            'enable_products'             => (bool) ($tenant['enable_products'] ?? false),
            'products_pickup_enabled'     => array_key_exists('products_pickup_enabled', $tenant) ? (bool) $tenant['products_pickup_enabled'] : true,
            'products_delivery_enabled'   => (bool) ($tenant['products_delivery_enabled'] ?? false),
            'store_cash_pickup_enabled'   => (bool) ($tenant['store_cash_pickup_enabled'] ?? false),
            'store_cash_delivery_enabled' => (bool) ($tenant['store_cash_delivery_enabled'] ?? false),
            'enable_promotions'           => (bool) ($tenant['enable_promotions'] ?? false),
            'enable_reviews'              => array_key_exists('enable_reviews', $tenant) ? (bool) $tenant['enable_reviews'] : true,
            'enable_retouch'              => (bool) ($tenant['enable_retouch'] ?? false),
            'retouch_payment_days_before' => max(0, min(30, (int) ($tenant['retouch_payment_days_before'] ?? 1))),
            'auto_confirm_appointments'   => (bool) ($tenant['auto_confirm_appointments'] ?? false),
            'schedule_slot_mode'          => ($tenant['schedule_slot_mode'] ?? 'free') === 'hourly' ? 'hourly' : 'free',
            'chat_retention_days'       => self::normalizeRetentionDays($tenant['chat_retention_days'] ?? 7),
            'mp_enabled'                => !empty($tenant['mp_public_key']) && !empty($tenant['mp_connected_at']),
            'mp_public_key'             => !empty($tenant['mp_connected_at']) ? ($tenant['mp_public_key'] ?? null) : null,
            'deposit_enabled'           => !empty($tenant['mp_connected_at']) && (bool) ($tenant['deposit_enabled'] ?? false),
            'deposit_percent'           => max(10, min(100, (int) ($tenant['deposit_percent'] ?? 50))),
            'accept_online_card'        => !empty($tenant['mp_connected_at']) && (array_key_exists('accept_online_card', $tenant) ? (bool) $tenant['accept_online_card'] : true),
            'accept_cash'               => (bool) ($tenant['accept_cash'] ?? false),
            'accept_transfer'           => (bool) ($tenant['accept_transfer'] ?? false),
            'transfer_bank'             => $tenant['transfer_bank'] ?? null,
            'transfer_clabe'            => $tenant['transfer_clabe'] ?? null,
            'transfer_holder'           => $tenant['transfer_holder'] ?? null,
            'google_client_id'          => ($gid = trim((string) ($_ENV['GOOGLE_CLIENT_ID'] ?? $_SERVER['GOOGLE_CLIENT_ID'] ?? (getenv('GOOGLE_CLIENT_ID') ?: '')))) !== '' ? $gid : null,
            'google_oauth_enabled'      => $gid !== '' && trim((string) ($_ENV['GOOGLE_CLIENT_SECRET'] ?? $_SERVER['GOOGLE_CLIENT_SECRET'] ?? (getenv('GOOGLE_CLIENT_SECRET') ?: ''))) !== '',
            'google_oauth_start_url'    => self::resolveGoogleOAuthStartUrl($gid),
            'logo_url'           => $tenant['logo_url'],
            'booking_notice'     => $tenant['booking_notice'],
            'whatsapp_number'    => $tenant['whatsapp_number'],
            'instagram_url'      => $tenant['instagram_url'],
            'facebook_url'       => $tenant['facebook_url'],
            'tiktok_url'         => $tenant['tiktok_url'],
            'x_url'              => $tenant['x_url'],
            'threads_url'        => $tenant['threads_url'],
            'business_schedules' => $this->schedules->forTenant((int) $tenant['id']),
            'closure'            => self::formatClosure($tenant),
            'booking'            => [
                'currency'           => $this->policy->currency,
                'timezone'           => $this->policy->timezone,
                'slot_interval'      => $this->policy->slotInterval,
                'min_notice_minutes' => $this->policy->minNoticeMinutes,
                'max_days_ahead'     => $this->policy->maxDaysAhead,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function get(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId);
        if ($tenant === null) {
            throw new NotFoundException('El negocio no existe.');
        }

        $tenant['enable_products'] = (bool) ($tenant['enable_products'] ?? false);
        $tenant['products_pickup_enabled'] = array_key_exists('products_pickup_enabled', $tenant) ? (bool) $tenant['products_pickup_enabled'] : true;
        $tenant['products_delivery_enabled'] = (bool) ($tenant['products_delivery_enabled'] ?? false);
        $tenant['store_cash_pickup_enabled'] = (bool) ($tenant['store_cash_pickup_enabled'] ?? false);
        $tenant['store_cash_delivery_enabled'] = (bool) ($tenant['store_cash_delivery_enabled'] ?? false);
        $tenant['enable_promotions'] = (bool) ($tenant['enable_promotions'] ?? false);
        $tenant['enable_reviews'] = array_key_exists('enable_reviews', $tenant) ? (bool) $tenant['enable_reviews'] : true;
        $tenant['enable_retouch'] = (bool) ($tenant['enable_retouch'] ?? false);
        $tenant['retouch_payment_days_before'] = max(0, min(30, (int) ($tenant['retouch_payment_days_before'] ?? 1)));
        $tenant['auto_confirm_appointments'] = (bool) ($tenant['auto_confirm_appointments'] ?? false);
        $tenant['schedule_slot_mode'] = ($tenant['schedule_slot_mode'] ?? 'free') === 'hourly' ? 'hourly' : 'free';
        $tenant['chat_retention_days'] = self::normalizeRetentionDays($tenant['chat_retention_days'] ?? 7);
        $tenant['has_seen_welcome'] = (bool) ($tenant['has_seen_welcome'] ?? false);
        $tenant['is_courtesy'] = (bool) ($tenant['is_courtesy'] ?? false);
        $tenant['mp_connected'] = !empty($tenant['mp_connected_at']);
        $tenant['deposit_enabled'] = (bool) ($tenant['deposit_enabled'] ?? false);
        $tenant['deposit_percent'] = max(10, min(100, (int) ($tenant['deposit_percent'] ?? 50)));
        $tenant['accept_online_card'] = array_key_exists('accept_online_card', $tenant) ? (bool) $tenant['accept_online_card'] : true;
        $tenant['accept_cash'] = (bool) ($tenant['accept_cash'] ?? false);
        $tenant['accept_transfer'] = (bool) ($tenant['accept_transfer'] ?? false);
        $tenant['transfer_bank'] = $tenant['transfer_bank'] ?? null;
        $tenant['transfer_clabe'] = $tenant['transfer_clabe'] ?? null;
        $tenant['transfer_holder'] = $tenant['transfer_holder'] ?? null;
        $tenant['business_schedules'] = $this->schedules->forTenant($tenantId);
        $tenant['closure'] = self::formatClosure($tenant);
        $tenant['subscription_info'] = $this->buildSubscriptionInfoAndNotify($tenant);

        return $tenant;
    }

    /**
     * Calcula días restantes de cortesía/prueba y dispara una sola vez el aviso por correo
     * cuando faltan 3 días o menos para vencer.
     *
     * @param array<string, mixed> $tenant
     * @return array<string, mixed>
     */
    private function buildSubscriptionInfoAndNotify(array $tenant): array
    {
        $status = (string) ($tenant['subscription_status'] ?? 'active');
        $isCourtesy = $status === 'courtesy' || !empty($tenant['is_courtesy']);
        $expiresRaw = trim((string) ($tenant['subscription_expires_at'] ?? ''));
        $ownerEmail = trim((string) ($tenant['owner_email'] ?? ''));

        $daysLeft = null;
        $expiresDateLabel = null;
        $trialExpiringSoon = false;
        $renewalExpiringSoon = false;
        $isExpired = false;
        $inGracePeriod = false;
        $graceDaysLeft = null;

        $latestPreapproval = $this->tenants->findLatestPreapprovalId((int) $tenant['id']);
        $autoRenews = !$isCourtesy && $latestPreapproval !== null && $latestPreapproval !== '';

        if ($expiresRaw !== '') {
            try {
                $exp = new DateTimeImmutable($expiresRaw);
                $now = new DateTimeImmutable('now');
                $todayMid = new DateTimeImmutable($now->format('Y-m-d') . ' 00:00:00');
                $expMid = new DateTimeImmutable($exp->format('Y-m-d') . ' 00:00:00');
                $rawDays = (int) $todayMid->diff($expMid)->format('%r%a');
                $isExpired = $exp->getTimestamp() < $now->getTimestamp() || $rawDays < 0;
                $daysLeft = max(0, $rawDays);
                $expiresDateLabel = $exp->format('d/m/Y');
                if ($isCourtesy) {
                    if ($isExpired) {
                        $trialCutoff = $exp->modify('+' . \App\Support\TenantSubscription::TRIAL_GRACE_DAYS . ' days');
                        if ($now <= $trialCutoff) {
                            $inGracePeriod = true;
                            $cutMid = new DateTimeImmutable($trialCutoff->format('Y-m-d') . ' 00:00:00');
                            $graceDaysLeft = max(0, (int) $todayMid->diff($cutMid)->format('%r%a'));
                            $trialExpiringSoon = true;
                        }
                    } elseif ($daysLeft <= 1) {
                        // En el panel solo aparece desde 1 día antes (5d y 3d se envían únicamente por correo).
                        $trialExpiringSoon = true;
                    }
                }
                if (!$isCourtesy && $status === 'active') {
                    if ($isExpired) {
                        $graceCutoff = $exp->modify('+' . \App\Support\TenantSubscription::GRACE_PERIOD_DAYS . ' days');
                        if ($now <= $graceCutoff) {
                            $inGracePeriod = true;
                            $cutMid = new DateTimeImmutable($graceCutoff->format('Y-m-d') . ' 00:00:00');
                            $graceDaysLeft = max(0, (int) $todayMid->diff($cutMid)->format('%r%a'));
                            $renewalExpiringSoon = true;
                        }
                    } elseif (!$autoRenews && $rawDays <= 1) {
                        // En el panel solo aparece desde 1 día antes (5d y 3d se envían únicamente por correo).
                        $renewalExpiringSoon = true;
                    }
                }
            } catch (\Throwable) {
            }
        }

        $renewUrl = 'https://mistudio.style/?renew=1'
            . ($ownerEmail !== '' ? '&email=' . rawurlencode($ownerEmail) : '');

        if (
            $trialExpiringSoon
            && empty($tenant['trial_reminder_sent_at'])
            && $ownerEmail !== ''
            && filter_var($ownerEmail, FILTER_VALIDATE_EMAIL) !== false
        ) {
            try {
                $this->mailer->sendTrialExpiringSoon(
                    $ownerEmail,
                    (string) ($tenant['owner_name'] ?: $tenant['name']),
                    (string) $tenant['name'],
                    (int) $daysLeft,
                    (string) $expiresDateLabel,
                    $renewUrl,
                );
                $this->tenants->markTrialReminderSent((int) $tenant['id']);
            } catch (\Throwable $e) {
                error_log('[TenantSettingsService] Error enviando aviso de fin de prueba: ' . $e->getMessage());
            }
        }

        $planSlug = (string) ($tenant['subscription_plan'] ?? '');
        $planLabel = match (true) {
            $planSlug === 'courtesy' || $isCourtesy => 'Cortesía / Prueba',
            $planSlug === 'mistudio-plus-1m'        => '1 Mes',
            $planSlug === 'mistudio-plus-3m'        => '3 Meses',
            $planSlug === 'mistudio-plus-12m'       => '1 Año',
            $planSlug !== ''                        => $planSlug,
            default                                 => 'MiStudio Plus',
        };
        $billingLabel = $isCourtesy
            ? 'Cortesía / Prueba · No se renueva'
            : ($autoRenews ? 'Cargo automático · Se renueva solo' : 'Pago único · No se renueva');

        $courtesyDaysLeft = 0;
        $paidDaysLeft = 0;
        if ($daysLeft !== null && $daysLeft > 0) {
            if ($isCourtesy) {
                $courtesyDaysLeft = $daysLeft;
            } else {
                $paidDaysLeft = $daysLeft;
            }
        }

        return [
            'status'                => $status,
            'is_courtesy'           => $isCourtesy,
            'auto_renews'           => $autoRenews,
            'plan'                  => $planSlug,
            'plan_label'            => $planLabel,
            'billing_label'         => $billingLabel,
            'expires_at'            => $expiresRaw !== '' ? $expiresRaw : null,
            'expires_date_label'    => $expiresDateLabel,
            'days_left'             => $daysLeft,
            'courtesy_days_left'    => $courtesyDaysLeft,
            'paid_days_left'        => $paidDaysLeft,
            'is_expired'            => $isExpired,
            'in_grace_period'       => $inGracePeriod,
            'grace_days_left'       => $graceDaysLeft,
            'trial_expiring_soon'   => $trialExpiringSoon,
            'renewal_expiring_soon' => $renewalExpiringSoon,
            'renew_url'             => $renewUrl,
        ];
    }

    /**
     * Guarda el horario general de trabajo y descanso del negocio.
     * Si el negocio aún no tiene ningún miembro del equipo, crea uno "de planta"
     * con horario completo para que el portal muestre disponibilidad de inmediato.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateSchedules(int $tenantId, array $input): array
    {
        $this->get($tenantId);
        $schedules = ScheduleValidator::validate($input['schedules'] ?? null);

        $this->transaction->run(function () use ($tenantId, $schedules): void {
            $this->schedules->replaceForTenant($tenantId, $schedules);

            if ($schedules !== [] && $this->staff->all($tenantId) === []) {
                $this->staff->create($tenantId, [
                    'name'                  => 'Atención general',
                    'specialty'             => 'Personal de planta',
                    'avatar_url'            => null,
                    'commission_rate'       => 0.0,
                    'is_active'             => true,
                    'use_business_schedule' => true,
                ]);
            }
        });

        return $this->get($tenantId);
    }

    /**
     * Activa o desactiva el cierre temporal del local.
     *
     * @param array<string, mixed> $input { is_closed: bool, date?: YYYY-MM-DD, time?: HH:MM, reason?: string }
     * @return array<string, mixed>
     */
    public function updateClosure(int $tenantId, array $input): array
    {
        $this->get($tenantId);

        $v = new Validator($input);
        $isClosed = $v->bool('is_closed', default: false);

        if (!$isClosed) {
            $this->tenants->updateClosure($tenantId, null, null);

            return $this->get($tenantId);
        }

        $date = $v->date('date', required: true);
        $time = $v->time('time', required: true);
        $reason = $v->string('reason', max: 255);
        $v->validate();

        $reopenAt = new DateTimeImmutable("{$date} {$time}:00");
        $now = new DateTimeImmutable('now');
        if ($reopenAt <= $now) {
            throw new ValidationException([
                'time' => 'La fecha y hora de reapertura debe ser posterior al momento actual.',
            ]);
        }

        $this->tenants->updateClosure($tenantId, $reopenAt->format('Y-m-d H:i:s'), $reason);

        return $this->get($tenantId);
    }

    /**
     * Estado normalizado del cierre temporal (solo activo si closed_until > ahora).
     *
     * @param array<string, mixed> $tenant
     * @return array{is_closed: bool, closed_until: ?string, date: ?string, time: ?string, reason: ?string}
     */
    public static function formatClosure(array $tenant, ?DateTimeImmutable $now = null): array
    {
        $raw = $tenant['closed_until'] ?? null;
        if (is_string($raw) && $raw !== '') {
            try {
                $until = new DateTimeImmutable($raw);
                $ref = $now ?? new DateTimeImmutable('now');
                if ($until > $ref) {
                    return [
                        'is_closed'    => true,
                        'closed_until' => $until->format('Y-m-d H:i:s'),
                        'date'         => $until->format('Y-m-d'),
                        'time'         => $until->format('H:i'),
                        'reason'       => $tenant['closure_reason'] ?? null,
                    ];
                }
            } catch (\Throwable) {
                // Valor inválido ignorado
            }
        }

        return [
            'is_closed'    => false,
            'closed_until' => null,
            'date'         => null,
            'time'         => null,
            'reason'       => null,
        ];
    }

    /**
     * Actualización parcial: los campos omitidos conservan su valor actual;
     * enviar "" o null en un campo opcional lo limpia.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $tenantId, array $input): array
    {
        $current = $this->get($tenantId);
        $merged = array_merge(
            $current,
            array_intersect_key($input, array_flip(TenantRepository::BRANDING_FIELDS)),
        );

        $v = new Validator($merged);
        $data = [
            'name'            => $v->string('name', required: true, max: 120, min: 2),
            'owner_name'      => $v->string('owner_name', max: 120),
            'owner_phone'     => $v->string('owner_phone', max: 30),
            'tagline'         => $v->string('tagline', max: 160),
            'staff_label'     => $v->string('staff_label', required: true, max: 50, min: 2),
            'address'         => $v->string('address', max: 255),
            'maps_url'        => $this->linkUrl($v, $merged, 'maps_url'),
            'primary_color'     => $v->hexColor('primary_color', required: true),
            'secondary_color'   => $v->hexColor('secondary_color', required: true),
            'theme_mode'        => $v->in('theme_mode', ['light', 'dark']) ?? 'light',
            'enable_products'             => $v->bool('enable_products', default: false),
            'products_pickup_enabled'     => $v->bool('products_pickup_enabled', default: true),
            'products_delivery_enabled'   => $v->bool('products_delivery_enabled', default: false),
            'store_cash_pickup_enabled'   => $v->bool('store_cash_pickup_enabled', default: false),
            'store_cash_delivery_enabled' => $v->bool('store_cash_delivery_enabled', default: false),
            'enable_promotions'           => $v->bool('enable_promotions', default: false),
            'enable_reviews'              => $v->bool('enable_reviews', default: true),
            'enable_retouch'              => $v->bool('enable_retouch', default: false),
            'retouch_payment_days_before' => $v->int('retouch_payment_days_before', min: 0, max: 30) ?? 1,
            'auto_confirm_appointments'   => $v->bool('auto_confirm_appointments', default: false),
            'schedule_slot_mode'          => $v->in('schedule_slot_mode', ['free', 'hourly']) ?? 'free',
            'chat_retention_days'       => $this->retentionDays($v, $merged),
            'deposit_enabled'           => $v->bool('deposit_enabled', default: false),
            'deposit_percent'           => $v->int('deposit_percent', min: 10, max: 100) ?? 50,
            'accept_online_card'        => $v->bool('accept_online_card', default: true),
            'accept_cash'               => $v->bool('accept_cash', default: false),
            'accept_transfer'           => $v->bool('accept_transfer', default: false),
            'transfer_bank'             => $v->string('transfer_bank', max: 100),
            'transfer_clabe'            => $v->string('transfer_clabe', max: 64),
            'transfer_holder'           => $v->string('transfer_holder', max: 120),
            'logo_url'                  => $this->imageUrl($v, $merged, 'logo_url'),
            'booking_notice'  => $v->string('booking_notice', max: 2000),
            'whatsapp_number' => $v->phone('whatsapp_number', countryCode: $this->policy->countryCode),
        ];
        foreach (self::SOCIAL_PROFILES as $field => $profileUrl) {
            $data[$field] = $this->linkUrl($v, $merged, $field, $profileUrl);
        }
        $v->validate();

        // Si Productos está activo, siempre garantizar al menos una modalidad de entrega activa
        if ($data['enable_products'] && !$data['products_pickup_enabled'] && !$data['products_delivery_enabled']) {
            $data['products_pickup_enabled'] = true;
        }

        $this->tenants->updateBranding($tenantId, $data);

        return $this->get($tenantId);
    }

    public static function normalizeRetentionDays(mixed $value): int
    {
        $int = is_numeric($value) ? (int) $value : 7;

        return in_array($int, self::CHAT_RETENTION_OPTIONS, true) ? $int : 7;
    }

    public function markWelcomeSeen(int $tenantId): array
    {
        $this->tenants->markWelcomeSeen($tenantId);

        return ['has_seen_welcome' => true];
    }

    /** @param array<string, mixed> $data */
    private function retentionDays(Validator $v, array $data): int
    {
        $raw = $data['chat_retention_days'] ?? 7;
        $int = filter_var($raw, FILTER_VALIDATE_INT);
        if ($int === false || !in_array($int, self::CHAT_RETENTION_OPTIONS, true)) {
            $v->addError('chat_retention_days', 'Elige una vigencia válida: 3, 7, 15 o 30 días.');

            return 7;
        }

        return $int;
    }

    /**
     * Acepta una URL externa (http/https) o una imagen subida al propio servidor
     * (/uploads/tenants/{id}/archivo.ext, generada por TenantMediaService).
     *
     * @param array<string, mixed> $data
     */
    private function imageUrl(Validator $v, array $data, string $field): ?string
    {
        $value = $data[$field] ?? null;
        if (is_string($value) && preg_match('#^(/[A-Za-z0-9._-]+)*/uploads/tenants/\d+/[A-Za-z0-9._-]+$#', $value)) {
            return $value;
        }

        return $v->url($field);
    }

    /**
     * Normaliza un link de red social o de mapa. Acepta:
     *   - "@minegocio" o "minegocio"   -> perfil completo (si la red lo permite)
     *   - "instagram.com/minegocio"     -> se le antepone https://
     *   - "https://..."                 -> tal cual
     * Vacío o null limpia el campo.
     *
     * @param array<string, mixed> $data
     */
    private function linkUrl(Validator $v, array $data, string $field, ?string $profileUrl = null): ?string
    {
        $value = trim((string) ($data[$field] ?? ''));
        if ($value === '') {
            return null;
        }

        if ($profileUrl !== null && preg_match('/^@?([A-Za-z0-9._-]{1,60})$/', $value, $m) && !preg_match('/\.(com|net|org|app|mx|me|gl)$/i', $value)) {
            $value = sprintf($profileUrl, $m[1]);
        } elseif (!preg_match('#^https?://#i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }

        $host = (string) parse_url($value, PHP_URL_HOST);
        if (filter_var($value, FILTER_VALIDATE_URL) === false || !str_contains($host, '.') || mb_strlen($value) > 255) {
            $v->addError($field, $profileUrl !== null
                ? 'Escribe tu usuario (@minegocio) o el link completo del perfil.'
                : 'Pega un link válido (ej. https://maps.app.goo.gl/...).');

            return null;
        }

        return $value;
    }

    /**
     * Resuelve enlaces cortos de Google Maps (maps.app.goo.gl / goo.gl/maps) con caché en disco
     * para extraer las coordenadas exactas del pin (!3dLAT!4dLNG) y devolver un embed centrado.
     */
    private static function resolveMapEmbedUrl(?string $mapsUrl, ?string $address): ?string
    {
        $url = trim((string) $mapsUrl);
        $addr = trim((string) $address);

        if ($url !== '') {
            if (preg_match('#google\.[^/]+/maps/embed#i', $url) === 1) {
                return $url;
            }

            $coords = self::extractMapCoords($url);
            if ($coords === null && preg_match('#^https?://(?:maps\.app\.goo\.gl|goo\.gl/maps|g\.co/kgs)/#i', $url) === 1) {
                $expanded = self::expandShortMapUrl($url);
                if ($expanded !== null) {
                    $coords = self::extractMapCoords($expanded);
                    if ($coords === null && preg_match('#/place/([^/?@]+)#i', $expanded, $pm) === 1) {
                        $placeQuery = urldecode(str_replace('+', ' ', $pm[1]));
                        if ($placeQuery !== '') {
                            return 'https://maps.google.com/maps?q=' . rawurlencode($placeQuery) . '&z=17&hl=es&output=embed';
                        }
                    }
                }
            }

            if ($coords !== null) {
                [$lat, $lng] = $coords;

                return "https://maps.google.com/maps?q=loc:{$lat},{$lng}&ll={$lat},{$lng}&z=17&hl=es&output=embed";
            }
        }

        if ($addr !== '') {
            return 'https://maps.google.com/maps?q=' . rawurlencode($addr) . '&z=17&hl=es&output=embed';
        }

        return null;
    }

    /** @return array{0: string, 1: string}|null */
    private static function extractMapCoords(string $text): ?array
    {
        // Prioridad 1: pin exacto de Google Maps (!3dLAT!4dLNG)
        if (preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $text, $m) === 1) {
            return [$m[1], $m[2]];
        }
        // Prioridad 2: query explícita (?q=LAT,LNG / ?ll=LAT,LNG / destination=LAT,LNG)
        if (preg_match('/[?&](?:q|ll|destination)=(?:loc:)?(-?\d{1,2}\.\d+)(?:%2C|,)(-?\d{1,3}\.\d+)/i', $text, $m) === 1) {
            return [$m[1], $m[2]];
        }
        // Prioridad 3: coordenadas de vista (@LAT,LNG)
        if (preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $text, $m) === 1) {
            return [$m[1], $m[2]];
        }

        return null;
    }

    private static function expandShortMapUrl(string $shortUrl): ?string
    {
        $cacheDir = dirname(__DIR__, 2) . '/var/cache/maps';
        $cacheFile = $cacheDir . '/' . sha1($shortUrl) . '.txt';
        if (is_file($cacheFile) && (time() - (int) @filemtime($cacheFile)) < 2592000) {
            $cached = trim((string) @file_get_contents($cacheFile));

            return $cached !== '' ? $cached : null;
        }

        if (!function_exists('curl_init')) {
            return null;
        }

        $ch = curl_init($shortUrl);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 6,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY         => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; MiStudioBot/1.0)',
        ]);
        @curl_exec($ch);
        $finalUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        if ($finalUrl !== '' && $finalUrl !== $shortUrl) {
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }
            @file_put_contents($cacheFile, $finalUrl);

            return $finalUrl;
        }

        return null;
    }

    /**
     * Paso 1 de desvinculación segura de Mercado Pago: envía un código de 6 dígitos al correo del dueño.
     *
     * @return array<string, mixed>
     */
    public function requestMpDisconnect(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('El negocio no existe.');
        if (empty($tenant['mp_connected_at'])) {
            throw new \App\Exceptions\ConflictException('Tu estudio no tiene una cuenta de Mercado Pago vinculada.', 'MP_NOT_CONNECTED');
        }

        $email = trim((string) ($tenant['owner_email'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException(['owner_email' => 'No hay un correo de titular válido para enviar el código de seguridad.']);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');
        $this->tenants->setMpDisconnectOtp($tenantId, password_hash($code, PASSWORD_DEFAULT), $expiresAt);

        $this->mailer->sendMpDisconnectCode(
            $email,
            (string) ($tenant['owner_name'] ?: $tenant['name']),
            (string) $tenant['name'],
            $code,
        );

        return [
            'ok'      => true,
            'email'   => $email,
            'message' => "Enviamos un código de 6 dígitos a {$email}. Ingrésalo abajo para confirmar la desvinculación.",
        ];
    }

    /**
     * Paso 2 de desvinculación segura de Mercado Pago: valida código OTP de 6 dígitos y desconecta.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function confirmMpDisconnect(int $tenantId, array $input): array
    {
        $v = new Validator($input);
        $code = trim((string) ($v->string('code', required: true, min: 4, max: 10) ?? ''));
        $v->validate();

        $otp = $this->tenants->getMpDisconnectOtp($tenantId);
        if ($otp === null || empty($otp['mp_disconnect_otp_hash']) || empty($otp['mp_disconnect_otp_expires_at'])) {
            throw new ValidationException(['code' => 'Primero solicita un código de verificación por correo.']);
        }

        if (new DateTimeImmutable((string) $otp['mp_disconnect_otp_expires_at']) < new DateTimeImmutable('now')) {
            $this->tenants->setMpDisconnectOtp($tenantId, null, null);
            throw new ValidationException(['code' => 'El código expiró. Solicita uno nuevo.']);
        }

        if (!password_verify($code, (string) $otp['mp_disconnect_otp_hash'])) {
            throw new ValidationException(['code' => 'Código incorrecto. Verifica tu correo e intenta de nuevo.']);
        }

        $this->tenants->setMpDisconnectOtp($tenantId, null, null);
        $this->tenants->disconnectMpOAuth($tenantId);

        return [
            'ok'          => true,
            'connected'   => false,
            'mp_apps_url' => 'https://www.mercadopago.com.mx/settings/account/apps',
            'message'     => 'Cuenta de Mercado Pago desvinculada de MiStudio. Si deseas revocar también el permiso desde Mercado Pago, puedes hacerlo desde tu panel de aplicaciones conectadas.',
        ];
    }

    /**
     * Lista los métodos de pago guardados del dueño para su suscripción (autosembra el método inicial si está vacío).
     *
     * @return list<array<string, mixed>>
     */
    public function listPaymentMethods(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('El negocio no existe.');
        $rows = $this->tenants->listPaymentMethods($tenantId);

        if ($rows === []) {
            $lastMethod = strtolower(trim((string) ($this->tenants->findLatestPaymentMethodType($tenantId) ?? '')));
            $preapproval = $this->tenants->findLatestPreapprovalId($tenantId);
            $email = trim((string) ($tenant['owner_email'] ?? ''));

            if ($preapproval !== null && $preapproval !== '') {
                $seedType = 'mp_account';
                $seedLabel = 'Mercado Pago (Cargo automático)';
                $seedHint = $email !== '' ? $email : 'Cuenta vinculada';
            } elseif ($lastMethod === 'spei') {
                $seedType = 'spei';
                $seedLabel = 'Transferencia SPEI';
                $seedHint = 'Pago único';
            } elseif (in_array($lastMethod, ['card_one_time', 'card_sandbox_payment'], true)) {
                $seedType = 'card';
                $seedLabel = 'Tarjeta (Débito / Crédito)';
                $seedHint = 'Pago único';
            } elseif (str_starts_with($lastMethod, 'external_')) {
                $seedType = 'external';
                $seedLabel = 'Pago externo registrado';
                $seedHint = 'Administración';
            } else {
                $seedType = 'mp_account';
                $seedLabel = 'Cuenta de suscripción MiStudio';
                $seedHint = $email !== '' ? $email : 'Método principal';
            }

            try {
                $this->tenants->addPaymentMethod($tenantId, $seedType, $seedLabel, $seedHint, true);
                $rows = $this->tenants->listPaymentMethods($tenantId);
            } catch (\Throwable) {
                return [[
                    'id'           => 0,
                    'method_type'  => $seedType,
                    'label'        => $seedLabel,
                    'account_hint' => $seedHint,
                    'is_primary'   => true,
                ]];
            }
        }

        return array_map(static fn (array $r): array => [
            'id'           => (int) $r['id'],
            'method_type'  => (string) $r['method_type'],
            'label'        => (string) $r['label'],
            'account_hint' => $r['account_hint'] ?? null,
            'is_primary'   => (bool) ($r['is_primary'] ?? false),
            'created_at'   => $r['created_at'] ?? null,
        ], $rows);
    }

    /**
     * Registra un nuevo método / cuenta de pago para la suscripción del dueño.
     *
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    public function addPaymentMethod(int $tenantId, array $input): array
    {
        $this->listPaymentMethods($tenantId);

        $v = new Validator($input);
        $type = $v->in('method_type', ['mp_account', 'card', 'spei']) ?? 'card';
        $label = $v->string('label', required: true, min: 2, max: 120);
        $hint = $v->string('account_hint', max: 120);
        $setPrimary = $v->bool('set_primary', default: false);
        $v->validate();

        $this->tenants->addPaymentMethod($tenantId, (string) $type, (string) $label, $hint, $setPrimary);

        return $this->listPaymentMethods($tenantId);
    }

    /** @return list<array<string, mixed>> */
    public function setPrimaryPaymentMethod(int $tenantId, int $methodId): array
    {
        $methods = $this->listPaymentMethods($tenantId);
        $exists = false;
        foreach ($methods as $m) {
            if ((int) $m['id'] === $methodId) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            throw new NotFoundException('Método de pago no encontrado.');
        }

        $this->tenants->setPrimaryPaymentMethod($tenantId, $methodId);

        return $this->listPaymentMethods($tenantId);
    }

    /**
     * Elimina un método de pago SOLO si existe al menos otro método registrado.
     *
     * @return list<array<string, mixed>>
     */
    public function deletePaymentMethod(int $tenantId, int $methodId): array
    {
        $methods = $this->listPaymentMethods($tenantId);
        if (count($methods) <= 1) {
            throw new \App\Exceptions\ConflictException(
                'No puedes quitar tu único método de pago. Primero registra otra cuenta o tarjeta.',
                'LAST_PAYMENT_METHOD',
            );
        }

        $target = null;
        $fallbackId = null;
        foreach ($methods as $m) {
            if ((int) $m['id'] === $methodId) {
                $target = $m;
            } elseif ($fallbackId === null) {
                $fallbackId = (int) $m['id'];
            }
        }
        if ($target === null) {
            throw new NotFoundException('Método de pago no encontrado.');
        }

        $this->tenants->deletePaymentMethod($tenantId, $methodId);
        if (!empty($target['is_primary']) && $fallbackId !== null) {
            $this->tenants->setPrimaryPaymentMethod($tenantId, $fallbackId);
        }

        return $this->listPaymentMethods($tenantId);
    }

    /**
     * Construye la URL pública del endpoint centralizado en el dominio raíz
     * (`https://mistudio.style/api/client-auth/google/start`) cuando Google OAuth
     * está configurado con client_id + client_secret (sin exponer jamás el secret).
     */
    private static function resolveGoogleOAuthStartUrl(string $googleClientId): ?string
    {
        $secret = trim((string) ($_ENV['GOOGLE_CLIENT_SECRET'] ?? $_SERVER['GOOGLE_CLIENT_SECRET'] ?? (getenv('GOOGLE_CLIENT_SECRET') ?: '')));
        if ($googleClientId === '' || $secret === '') {
            return null;
        }

        $redirectUri = trim((string) ($_ENV['GOOGLE_REDIRECT_URI'] ?? $_SERVER['GOOGLE_REDIRECT_URI'] ?? (getenv('GOOGLE_REDIRECT_URI') ?: '')));
        if ($redirectUri !== '' && preg_match('#^(https?://[^/]+)(/.*)?$#i', $redirectUri, $m) === 1) {
            $origin = rtrim($m[1], '/');
            $path = (string) ($m[2] ?? '');
            if (str_ends_with($path, '/api/client-auth/google/callback')) {
                $prefix = substr($path, 0, -strlen('/api/client-auth/google/callback'));

                return $origin . $prefix . '/api/client-auth/google/start';
            }

            return $origin . '/api/client-auth/google/start';
        }

        $appUrl = rtrim((string) ($_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? (getenv('APP_URL') ?: 'https://mistudio.style')), '/');
        $basePath = rtrim((string) ($_ENV['APP_BASE_PATH'] ?? $_SERVER['APP_BASE_PATH'] ?? (getenv('APP_BASE_PATH') ?: '')), '/');

        return $appUrl . $basePath . '/api/client-auth/google/start';
    }
}
