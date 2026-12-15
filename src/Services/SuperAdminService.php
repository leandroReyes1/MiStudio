<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\PaymentRepository;
use App\Repositories\SubscriptionPlanRepository;
use App\Repositories\TenantRepository;
use App\Support\StudioUrl;
use App\Support\Validator;
use DateTimeImmutable;

/**
 * Servicio exclusivo para MiStudio Control (https://control.mistudio.style).
 * Gestiona suscriptores (estudios), vigencias, altas manuales/cortesías, suspensiones/cancelaciones
 * (sincronizadas con ID y opcionalmente Mercado Pago) y precios globales de los 3 planes MiStudio Plus.
 */
final class SuperAdminService
{
    private const VALID_STATUSES = ['active', 'courtesy', 'past_due', 'suspended', 'cancelled', 'pending_payment'];

    public function __construct(
        private readonly TenantRepository $tenants,
        private readonly PaymentRepository $payments,
        private readonly SubscriptionPlanRepository $plans,
        private readonly OnboardingService $onboarding,
        private readonly MercadoPagoService $mpService,
        private readonly MercadoPagoClient $mpClient,
        private readonly string $appUrl,
        private readonly string $basePath,
        private readonly string $baseDomain,
        private readonly bool $useSubdomains,
    ) {
    }

    /**
     * Resumen general (KPIs), listado de suscriptores con filtros y planes actuales.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function overview(array $filters = []): array
    {
        $rawRows = $this->tenants->allForSuperAdmin();
        $plans = $this->plans->allActive();
        $planMap = [];
        foreach ($plans as $p) {
            $planMap[(string) $p['slug']] = $p;
        }

        $now = new DateTimeImmutable('now');
        $enriched = [];

        $stats = [
            'total'               => 0,
            'active'              => 0,
            'courtesy'            => 0,
            'expiring_soon'       => 0,
            'expired'             => 0,
            'suspended_cancelled' => 0,
            'mp_connected'        => 0,
        ];

        foreach ($rawRows as $row) {
            $item = $this->enrichTenant($row, $planMap, $now);
            $enriched[] = $item;

            $stats['total']++;
            $st = (string) $item['subscription_status'];
            if ($st === 'active') {
                $stats['active']++;
            } elseif ($st === 'courtesy') {
                $stats['courtesy']++;
            } elseif (in_array($st, ['suspended', 'cancelled'], true)) {
                $stats['suspended_cancelled']++;
            }

            if ($item['is_expiring_soon'] && in_array($st, ['active', 'courtesy'], true)) {
                $stats['expiring_soon']++;
            }
            if ($item['is_expired'] && in_array($st, ['active', 'courtesy', 'past_due'], true)) {
                $stats['expired']++;
            }
            if ($item['mp_connected']) {
                $stats['mp_connected']++;
            }
        }

        $revenue = $this->payments->sumApprovedSubscriptions();
        $stats['revenue_total'] = $revenue['total'];
        $stats['revenue_month'] = $revenue['month'];

        $statusFilter = strtolower(trim((string) ($filters['status'] ?? '')));
        $planFilter = strtolower(trim((string) ($filters['plan'] ?? '')));
        $search = strtolower(trim((string) ($filters['q'] ?? '')));

        $filtered = array_values(array_filter($enriched, static function (array $item) use ($statusFilter, $planFilter, $search): bool {
            if ($statusFilter !== '' && $statusFilter !== 'all') {
                if ($statusFilter === 'expiring') {
                    if (!$item['is_expiring_soon'] && !$item['is_expired']) {
                        return false;
                    }
                } elseif ($statusFilter === 'inactive') {
                    if (!in_array($item['subscription_status'], ['suspended', 'cancelled', 'past_due'], true)) {
                        return false;
                    }
                } elseif ($item['subscription_status'] !== $statusFilter) {
                    return false;
                }
            }

            if ($planFilter !== '' && $planFilter !== 'all' && strtolower((string) $item['subscription_plan']) !== $planFilter) {
                return false;
            }

            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($item['name'] ?? ''),
                    (string) ($item['slug'] ?? ''),
                    (string) ($item['owner_name'] ?? ''),
                    (string) ($item['owner_email'] ?? ''),
                    (string) ($item['owner_phone'] ?? ''),
                ]));
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        return [
            'stats'         => $stats,
            'subscribers'   => $filtered,
            'plans'         => $plans,
            'mp_is_sandbox' => $this->mpClient->isSandbox(),
        ];
    }

    /** Detalle completo de un suscriptor + historial de pagos de suscripción. @return array<string, mixed> */
    public function subscriberDetail(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Suscriptor no encontrado.');
        $plans = $this->plans->allActive();
        $planMap = [];
        foreach ($plans as $p) {
            $planMap[(string) $p['slug']] = $p;
        }

        $tenant['mp_preapproval_id'] = $this->tenants->findLatestPreapprovalId($tenantId);
        $enriched = $this->enrichTenant($tenant, $planMap, new DateTimeImmutable('now'));
        $payments = $this->payments->listSubscriptionPaymentsByTenant($tenantId, 40);

        return [
            'subscriber' => $enriched,
            'payments'   => array_map(static function (array $p): array {
                $p['id'] = (int) $p['id'];
                $p['amount'] = round((float) ($p['amount'] ?? 0), 2);

                return $p;
            }, $payments),
        ];
    }

    /**
     * Alta manual de un negocio (cortesía o pago externo) desde MiStudio Control.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createSubscriber(array $input): array
    {
        $v = new Validator($input);
        $businessName = $v->string('business_name', required: true, min: 2, max: 120);
        $ownerName = $v->string('owner_name', required: true, min: 2, max: 120);
        $ownerEmail = $v->email('owner_email', required: true);
        $ownerPhone = $v->string('owner_phone', max: 30);
        $recoveryEmail = $v->email('recovery_email');
        $status = $v->in('status', ['courtesy', 'active']) ?? 'courtesy';
        $period = $v->in('period', ['trial', 'days', '15d', '1m', '3m', '12m', 'custom', 'unlimited']) ?? 'trial';
        $customExpires = $v->string('expires_at', max: 30);
        $paymentMethod = $v->in('payment_method', ['external_cash', 'external_transfer', 'external_other']) ?? 'external_cash';
        $v->validate();

        $configuredTrial = $this->plans->getTrialDays();
        $customDays = isset($input['custom_days']) && $input['custom_days'] !== '' ? (int) $input['custom_days'] : $configuredTrial;
        if ($period === 'days' && ($customDays < 1 || $customDays > 365)) {
            throw new ValidationException(['custom_days' => 'Ingresa entre 1 y 365 días.']);
        }

        $includeTrial = !empty($input['include_trial_days']);
        $bonusTrialDays = 0;
        if ($status === 'active' && $includeTrial && in_array($period, ['1m', '3m', '12m'], true)) {
            $rawBonus = array_key_exists('bonus_trial_days', $input) && $input['bonus_trial_days'] !== ''
                ? (int) $input['bonus_trial_days']
                : $configuredTrial;
            $bonusTrialDays = max(0, min(90, $rawBonus));
        }

        $expiresAt = $this->resolveExpirationInput($period, $customExpires, null, $period === 'trial' ? max(1, $configuredTrial ?: 15) : $customDays, $bonusTrialDays);
        $planSlug = match ($period) {
            '1m'    => $status === 'courtesy' ? 'courtesy' : 'mistudio-plus-1m',
            '3m'    => $status === 'courtesy' ? 'courtesy' : 'mistudio-plus-3m',
            '12m'   => $status === 'courtesy' ? 'courtesy' : 'mistudio-plus-12m',
            default => $status === 'courtesy' ? 'courtesy' : 'mistudio-plus-1m',
        };

        $payload = [
            'business_name'  => $businessName,
            'owner_name'     => $ownerName,
            'owner_email'    => $ownerEmail,
            'owner_phone'    => $ownerPhone,
            'recovery_email' => $recoveryEmail,
            'expires_at'     => $expiresAt,
        ];

        $created = $this->onboarding->provisionCourtesyInternal($payload);
        $tenantId = (int) ($created['tenant_id'] ?? 0);

        if ($tenantId > 0) {
            if ($status === 'active') {
                $this->tenants->updateSubscriptionStatus($tenantId, 'active', $expiresAt, $expiresAt, $planSlug);
                $this->tenants->updateIsCourtesy($tenantId, false);
                $this->tenants->clearTrialReminder($tenantId);
                $this->tenants->clearRenewalReminders($tenantId);

                $amount = isset($input['payment_amount']) && $input['payment_amount'] !== '' ? round((float) $input['payment_amount'], 2) : 0.0;
                if ($amount > 0) {
                    $this->payments->record([
                        'tenant_id'      => $tenantId,
                        'kind'           => 'subscription',
                        'reference_id'   => $tenantId,
                        'payment_method' => $paymentMethod,
                        'amount'         => $amount,
                        'currency'       => 'MXN',
                        'status'         => 'approved',
                        'raw_payload'    => (string) json_encode([
                            'source'           => 'superadmin_create',
                            'period'           => $period,
                            'bonus_trial_days' => $bonusTrialDays,
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
            } elseif ($expiresAt !== null) {
                $this->tenants->updateSubscriptionStatus($tenantId, 'courtesy', $expiresAt, $expiresAt, 'courtesy');
                $this->tenants->updateIsCourtesy($tenantId, true);
            }
        }

        return $created + [
            'subscription_status' => $status,
            'subscription_plan'   => $planSlug,
            'expires_at'          => $expiresAt,
            'bonus_trial_days'    => $bonusTrialDays,
        ];
    }

    /**
     * Registra un pago externo (efectivo, transferencia directa, etc.) para un suscriptor existente:
     * suma el periodo a su vigencia, lo activa en MiStudio y en ID, y registra el ingreso en historial.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function recordExternalPayment(int $tenantId, array $input): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Suscriptor no encontrado.');

        $v = new Validator($input);
        $period = $v->in('period', ['1m', '3m', '12m', 'days']) ?? '1m';
        $method = $v->in('method', ['external_cash', 'external_transfer', 'external_other']) ?? 'external_cash';
        $note = $v->string('note', max: 200);
        $v->validate();

        $customDays = isset($input['custom_days']) && $input['custom_days'] !== '' ? (int) $input['custom_days'] : 30;
        if ($period === 'days' && ($customDays < 1 || $customDays > 365)) {
            throw new ValidationException(['custom_days' => 'Ingresa entre 1 y 365 días.']);
        }

        $amount = isset($input['amount']) && $input['amount'] !== '' ? round((float) $input['amount'], 2) : 0.0;
        if ($amount < 0 || $amount > 100000) {
            throw new ValidationException(['amount' => 'El monto debe estar entre $0 y $100,000 MXN.']);
        }

        $base = new DateTimeImmutable('now');
        $currentExpiry = $tenant['subscription_expires_at'] ?: ($tenant['subscription_renews_at'] ?: null);
        if (is_string($currentExpiry) && trim($currentExpiry) !== '') {
            try {
                $parsed = new DateTimeImmutable($currentExpiry);
                if ($parsed > $base) {
                    $base = $parsed;
                }
            } catch (\Throwable) {
            }
        }

        $nextExpiry = match ($period) {
            '1m'   => $base->modify('+1 month')->format('Y-m-d H:i:s'),
            '3m'   => $base->modify('+3 months')->format('Y-m-d H:i:s'),
            '12m'  => $base->modify('+12 months')->format('Y-m-d H:i:s'),
            'days' => $base->modify("+{$customDays} days")->format('Y-m-d H:i:s'),
        };

        $planSlug = match ($period) {
            '1m'   => 'mistudio-plus-1m',
            '3m'   => 'mistudio-plus-3m',
            '12m'  => 'mistudio-plus-12m',
            default => (string) ($tenant['subscription_plan'] ?: 'mistudio-plus-1m'),
        };

        $syncRes = $this->onboarding->setTenantSubscriptionStatus($tenantId, 'active', $nextExpiry, $planSlug);
        $this->tenants->updateIsCourtesy($tenantId, false);
        $this->tenants->clearTrialReminder($tenantId);
        $this->tenants->clearRenewalReminders($tenantId);

        $this->payments->record([
            'tenant_id'      => $tenantId,
            'kind'           => 'subscription',
            'reference_id'   => $tenantId,
            'payment_method' => $method,
            'amount'         => $amount,
            'currency'       => 'MXN',
            'status'         => 'approved',
            'raw_payload'    => (string) json_encode([
                'source'      => 'superadmin_record_payment',
                'period'      => $period,
                'custom_days' => $period === 'days' ? $customDays : null,
                'note'        => $note,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return $syncRes + [
            'expires_at'     => $nextExpiry,
            'plan_slug'      => $planSlug,
            'amount'         => $amount,
            'payment_method' => $method,
        ];
    }

    /**
     * Reenvía las credenciales de acceso al dueño del estudio regenerando su contraseña temporal en ID
     * (sin alterar ninguno de los datos del estudio).
     *
     * @return array<string, mixed>
     */
    public function resendCredentials(int $tenantId): array
    {
        return $this->onboarding->resendStudioCredentials($tenantId);
    }

    /**
     * Elimina permanentemente un estudio desde MiStudio Control:
     *  - Cancela suscripción recurrente en Mercado Pago si tenía una.
     *  - Elimina/desactiva al usuario en ID (respetando SUPERADMIN_EMAILS).
     *  - Borra el registro del estudio en MiStudio.
     *
     * @return array<string, mixed>
     */
    public function deleteSubscriber(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Suscriptor no encontrado.');

        $preapprovalId = $this->tenants->findLatestPreapprovalId($tenantId);
        if ($preapprovalId !== null && $preapprovalId !== '') {
            try {
                $this->mpClient->cancelPreapproval($preapprovalId);
            } catch (\Throwable) {
                // Continuar aunque ya estuviera cancelado en MP
            }
        }

        $idRemoved = $this->onboarding->removeStudioOwnerInId($tenant);
        $this->tenants->deleteById($tenantId);

        return [
            'deleted'    => true,
            'tenant_id'  => $tenantId,
            'slug'       => (string) $tenant['slug'],
            'id_removed' => $idRemoved,
        ];
    }

    /**
     * Actualiza estado, periodo/vigencia y plan de un suscriptor, sincroniza con ID y opcionalmente
     * cancela su cobro recurrente (preapproval) en Mercado Pago.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateSubscription(int $tenantId, array $input): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Suscriptor no encontrado.');

        $v = new Validator($input);
        $status = $v->in('status', self::VALID_STATUSES) ?? (string) $tenant['subscription_status'];
        $planSlug = $v->string('plan_slug', max: 64);
        $name = array_key_exists('name', $input) ? $v->string('name', min: 2, max: 120) : null;
        $ownerName = array_key_exists('owner_name', $input) ? $v->string('owner_name', min: 2, max: 120) : null;
        $ownerEmail = array_key_exists('owner_email', $input) && trim((string) $input['owner_email']) !== ''
            ? $v->email('owner_email')
            : null;
        $ownerPhone = array_key_exists('owner_phone', $input) ? $v->string('owner_phone', max: 30) : null;
        $extendMonths = isset($input['extend_months']) && $input['extend_months'] !== '' && $input['extend_months'] !== null
            ? (int) $input['extend_months']
            : null;
        $extendDays = isset($input['extend_days']) && $input['extend_days'] !== '' && $input['extend_days'] !== null
            ? (int) $input['extend_days']
            : null;
        $customExpires = $v->string('expires_at', max: 30);
        $paymentMethod = $v->in('payment_method', ['external_cash', 'external_transfer', 'external_other']) ?? 'external_cash';
        $v->validate();

        if ($extendMonths !== null && ($extendMonths < 1 || $extendMonths > 36)) {
            throw new ValidationException(['extend_months' => 'Los meses a extender deben estar entre 1 y 36.']);
        }
        if ($extendDays !== null && ($extendDays < 1 || $extendDays > 365)) {
            throw new ValidationException(['extend_days' => 'Los días a extender deben estar entre 1 y 365.']);
        }

        // Actualiza datos editables del negocio / dueño si fueron enviados
        $profileUpdates = [];
        if ($name !== null && $name !== '') {
            $profileUpdates['name'] = $name;
        }
        if ($ownerName !== null && $ownerName !== '') {
            $profileUpdates['owner_name'] = $ownerName;
        }
        if ($ownerEmail !== null && $ownerEmail !== '') {
            $profileUpdates['owner_email'] = strtolower(trim($ownerEmail));
        }
        if (array_key_exists('owner_phone', $input)) {
            $cleanPhone = $ownerPhone !== null ? trim($ownerPhone) : '';
            $profileUpdates['owner_phone'] = $cleanPhone !== '' ? $cleanPhone : null;
            if ($cleanPhone !== '') {
                $profileUpdates['whatsapp_number'] = $cleanPhone;
            }
        }
        if ($profileUpdates !== []) {
            $this->tenants->updateSuperAdminProfile($tenantId, $profileUpdates);
        }

        $currentExpiry = $tenant['subscription_expires_at'] ?: ($tenant['subscription_renews_at'] ?: null);
        $nextExpiry = null;

        if ($extendMonths !== null || $extendDays !== null) {
            $base = new DateTimeImmutable('now');
            if (is_string($currentExpiry) && trim($currentExpiry) !== '') {
                try {
                    $parsed = new DateTimeImmutable($currentExpiry);
                    if ($parsed > $base) {
                        $base = $parsed;
                    }
                } catch (\Throwable) {
                    // usa ahora
                }
            }
            if ($extendMonths !== null) {
                $base = $base->modify("+{$extendMonths} months");
            }
            if ($extendDays !== null) {
                $base = $base->modify("+{$extendDays} days");
            }
            $nextExpiry = $base->format('Y-m-d H:i:s');
        } elseif ($customExpires !== null && trim($customExpires) !== '') {
            $nextExpiry = $this->normalizeDateInput($customExpires);
        }

        $cancelMp = !empty($input['cancel_mp']) || $status === 'cancelled';
        $pauseMp = $status === 'suspended' && !$cancelMp && ($input['pause_mp'] ?? true);
        $resumeMp = $status === 'active' && ($input['resume_mp'] ?? true);
        $mpCancelled = false;
        $mpPaused = false;
        $mpResumed = false;
        $mpCancelNote = null;

        $preapprovalId = $this->tenants->findLatestPreapprovalId($tenantId);
        if ($cancelMp && in_array($status, ['cancelled', 'suspended'], true)) {
            if ($preapprovalId !== null && $preapprovalId !== '') {
                try {
                    $mpRes = $this->mpClient->cancelPreapproval($preapprovalId);
                    $mpCancelled = true;
                    $mpCancelNote = 'Suscripción cancelada en Mercado Pago (' . $preapprovalId . '). No se harán más cobros.';
                    $this->payments->updateStatusByPreapprovalId(
                        $preapprovalId,
                        'cancelled',
                        (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    );
                } catch (AppException $e) {
                    $mpCancelNote = 'No se pudo cancelar en Mercado Pago (' . $e->getMessage() . '). El estado en MiStudio e ID sí se actualizó.';
                }
            } else {
                $mpCancelNote = 'Este estudio no tiene una suscripción recurrente registrada en Mercado Pago.';
            }
        } elseif ($pauseMp && $preapprovalId !== null && $preapprovalId !== '') {
            try {
                $mpRes = $this->mpClient->pausePreapproval($preapprovalId);
                $mpPaused = true;
                $mpCancelNote = 'Cobros pausados en Mercado Pago (' . $preapprovalId . '). No se le cobrará mientras esté suspendido.';
                $this->payments->updateStatusByPreapprovalId(
                    $preapprovalId,
                    'paused',
                    (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                );
            } catch (AppException $e) {
                $mpCancelNote = 'Cuenta suspendida, pero no se pudo pausar en Mercado Pago (' . $e->getMessage() . ').';
            }
        } elseif ($resumeMp && $preapprovalId !== null && $preapprovalId !== '' && (string) ($tenant['subscription_status'] ?? '') === 'suspended') {
            try {
                $mpRes = $this->mpClient->resumePreapproval($preapprovalId);
                $mpResumed = true;
                $mpCancelNote = 'Cobros reanudados en Mercado Pago (' . $preapprovalId . ').';
                $this->payments->updateStatusByPreapprovalId(
                    $preapprovalId,
                    'authorized',
                    (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                );
            } catch (AppException $e) {
                $mpCancelNote = 'Cuenta reactivada, pero Mercado Pago indicó: ' . $e->getMessage();
            }
        }

        $effectivePlan = $planSlug !== null && trim($planSlug) !== ''
            ? trim($planSlug)
            : ($status === 'courtesy' && ($tenant['subscription_plan'] ?? '') === '' ? 'courtesy' : null);

        $result = $this->onboarding->setTenantSubscriptionStatus(
            $tenantId,
            $status,
            $nextExpiry,
            $effectivePlan,
        );

        if ($status === 'courtesy') {
            $this->tenants->updateIsCourtesy($tenantId, true);
            $this->tenants->updateSuspensionReason($tenantId, null);
        } elseif ($status === 'active') {
            $this->tenants->updateIsCourtesy($tenantId, false);
            $this->tenants->updateSuspensionReason($tenantId, null);
        } elseif ($status === 'suspended' && array_key_exists('suspension_reason', $input)) {
            $reasonRaw = is_string($input['suspension_reason']) ? trim($input['suspension_reason']) : '';
            $this->tenants->updateSuspensionReason($tenantId, $reasonRaw !== '' ? $reasonRaw : null);
        }

        if ($nextExpiry !== null) {
            $this->tenants->clearTrialReminder($tenantId);
            $this->tenants->clearRenewalReminders($tenantId);
        }

        if (!empty($input['record_payment'])) {
            $amount = isset($input['payment_amount']) && $input['payment_amount'] !== '' ? round((float) $input['payment_amount'], 2) : 0.0;
            if ($amount > 0 && $amount <= 100000) {
                $this->payments->record([
                    'tenant_id'      => $tenantId,
                    'kind'           => 'subscription',
                    'reference_id'   => $tenantId,
                    'payment_method' => $paymentMethod,
                    'amount'         => $amount,
                    'currency'       => 'MXN',
                    'status'         => 'approved',
                    'raw_payload'    => (string) json_encode([
                        'source'        => 'superadmin_edit',
                        'extend_months' => $extendMonths,
                        'extend_days'   => $extendDays,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }
        }

        $updated = $this->tenants->findById($tenantId);

        return $result + [
            'subscription_expires_at' => $updated['subscription_expires_at'] ?? $updated['subscription_renews_at'] ?? null,
            'subscription_plan'       => $updated['subscription_plan'] ?? null,
            'mp_cancelled'            => $mpCancelled,
            'mp_paused'               => $mpPaused,
            'mp_resumed'              => $mpResumed,
            'mp_cancel_note'          => $mpCancelNote,
        ];
    }

    /**
     * Actualiza precios y duración (frecuencia/unidad) de los 3 planes globales de MiStudio Plus
     * y los sincroniza con Mercado Pago.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updatePlansAndSync(array $input): array
    {
        $items = $input['plans'] ?? null;
        if (!is_array($items) || $items === []) {
            throw new ValidationException(['plans' => 'Envía los planes con sus precios a actualizar.']);
        }

        $forceCreate = !array_key_exists('force_create', $input) || !empty($input['force_create']);

        foreach ($items as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = (int) ($item['id'] ?? 0);
            $amount = isset($item['transaction_amount']) ? (float) $item['transaction_amount'] : 0.0;

            $existing = $id > 0 ? $this->plans->findById($id) : null;
            if ($existing === null) {
                throw new ValidationException(["plans.{$idx}.id" => 'Plan no encontrado.']);
            }
            if ($amount < 1.0 || $amount > 100000.0) {
                throw new ValidationException(["plans.{$idx}.transaction_amount" => 'El precio debe estar entre $1 y $100,000 MXN.']);
            }

            $freqType = isset($item['frequency_type'])
                ? strtolower(trim((string) $item['frequency_type']))
                : (string) ($existing['frequency_type'] ?? 'months');
            if (!in_array($freqType, ['months', 'days'], true)) {
                throw new ValidationException(["plans.{$idx}.frequency_type" => 'La unidad de tiempo debe ser meses o días.']);
            }

            $freq = isset($item['frequency']) && $item['frequency'] !== ''
                ? (int) $item['frequency']
                : (int) ($existing['frequency'] ?? 1);
            $maxFreq = $freqType === 'days' ? 255 : 36;
            if ($freq < 1 || $freq > $maxFreq) {
                $unitTxt = $freqType === 'days' ? "días (1 a {$maxFreq})" : "meses (1 a {$maxFreq})";
                throw new ValidationException(["plans.{$idx}.frequency" => "La duración debe estar entre {$unitTxt}."]);
            }

            [$billingLabel, $planName] = $this->formatPlanDurationLabels($freq, $freqType);
            $durationChanged = ((int) $existing['frequency'] !== $freq)
                || ((string) $existing['frequency_type'] !== $freqType);

            $this->plans->updatePlanConfig($id, $amount, $freq, $freqType, $billingLabel, $planName);

            // Mercado Pago no permite alterar frequency/frequency_type sobre un preapproval_plan existente:
            // limpiamos el ID para que syncPlansInternal cree un plan nuevo limpio con la nueva duración.
            if ($durationChanged && !$forceCreate) {
                $this->plans->clearMercadoPagoPlan($id);
            }
        }

        if (array_key_exists('trial_days', $input)) {
            $trialDays = (int) $input['trial_days'];
            if ($trialDays < 0 || $trialDays > 90) {
                throw new ValidationException(['trial_days' => 'Los días de prueba deben estar entre 0 y 90.']);
            }
            $this->plans->updateTrialDaysForAll($trialDays);
        }

        return $this->mpService->syncPlansInternal(['force_create' => $forceCreate]);
    }

    /** @return array{0: string, 1: string} [billing_label, name] */
    private function formatPlanDurationLabels(int $frequency, string $frequencyType): array
    {
        if ($frequencyType === 'days') {
            $label = $frequency === 1 ? '1 Día' : "{$frequency} Días";

            return [$label, "MiStudio Plus - {$label}"];
        }

        return match ($frequency) {
            1       => ['1 Mes', 'MiStudio Plus - Mensual'],
            3       => ['3 Meses', 'MiStudio Plus - Trimestral'],
            6       => ['6 Meses', 'MiStudio Plus - Semestral'],
            12      => ['1 Año', 'MiStudio Plus - Anual'],
            24      => ['2 Años', 'MiStudio Plus - 2 Años'],
            default => ["{$frequency} Meses", "MiStudio Plus - {$frequency} Meses"],
        };
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $planMap
     * @return array<string, mixed>
     */
    private function enrichTenant(array $row, array $planMap, DateTimeImmutable $now): array
    {
        $slug = (string) ($row['slug'] ?? '');
        $planSlug = (string) ($row['subscription_plan'] ?? '');
        $effectiveExpires = !empty($row['subscription_expires_at'])
            ? (string) $row['subscription_expires_at']
            : (!empty($row['subscription_renews_at']) ? (string) $row['subscription_renews_at'] : null);

        $daysRemaining = null;
        $isExpired = false;
        $isExpiringSoon = false;

        if ($effectiveExpires !== null) {
            try {
                $expDt = new DateTimeImmutable($effectiveExpires);
                $todayMid = new DateTimeImmutable($now->format('Y-m-d') . ' 00:00:00');
                $expMid = new DateTimeImmutable($expDt->format('Y-m-d') . ' 00:00:00');
                $daysRemaining = (int) $todayMid->diff($expMid)->format('%r%a');
                $isExpired = $expDt->getTimestamp() < $now->getTimestamp() || $daysRemaining < 0;
                $isExpiringSoon = !$isExpired && $daysRemaining <= 7;
            } catch (\Throwable) {
                $daysRemaining = null;
            }
        }

        $planLabel = match (true) {
            isset($planMap[$planSlug]) => (string) ($planMap[$planSlug]['billing_label'] ?? $planMap[$planSlug]['name']),
            $planSlug === 'courtesy' || !empty($row['is_courtesy']) => 'Cortesía',
            $planSlug === 'mistudio-plus-1m'  => '1 Mes',
            $planSlug === 'mistudio-plus-3m'  => '3 Meses',
            $planSlug === 'mistudio-plus-12m' => '1 Año',
            $planSlug !== ''                  => $planSlug,
            default                           => 'Sin plan',
        };

        $status = (string) ($row['subscription_status'] ?? 'active');
        $lastMethod = strtolower(trim((string) ($row['last_payment_method'] ?? '')));
        $hasPreapproval = !empty($row['mp_preapproval_id']);
        $isOneTimeMethod = in_array($lastMethod, ['card_one_time', 'card_sandbox_payment', 'spei'], true);

        if ($status === 'courtesy' || !empty($row['is_courtesy'])) {
            $billingType = 'courtesy';
            $autoRenews = false;
            $billingLabel = 'Cortesía · No se renueva';
        } elseif ($hasPreapproval && !$isOneTimeMethod) {
            $billingType = 'automatic';
            $autoRenews = true;
            $billingLabel = 'Automático · Se renueva solo';
        } elseif ($isOneTimeMethod || (float) ($row['total_paid'] ?? 0) > 0) {
            $billingType = 'one_time';
            $autoRenews = false;
            $billingLabel = $lastMethod === 'spei'
                ? 'Pago único (SPEI) · No se renueva'
                : 'Pago único · No se renueva';
        } else {
            $billingType = 'manual';
            $autoRenews = false;
            $billingLabel = 'Manual · No se renueva';
        }

        return [
            'id'                      => (int) $row['id'],
            'name'                    => (string) ($row['name'] ?? ''),
            'slug'                    => $slug,
            'owner_name'              => $row['owner_name'] ?? null,
            'owner_email'             => $row['owner_email'] ?? null,
            'owner_phone'             => $row['owner_phone'] ?? ($row['whatsapp_number'] ?? null),
            'external_owner_id'       => $row['external_owner_id'] ?? null,
            'subscription_status'     => $status,
            'subscription_plan'       => $planSlug,
            'plan_label'              => $planLabel,
            'subscription_renews_at'  => $row['subscription_renews_at'] ?? null,
            'subscription_expires_at' => $effectiveExpires,
            'days_remaining'          => $daysRemaining,
            'is_expired'              => $isExpired,
            'is_expiring_soon'        => $isExpiringSoon,
            'is_courtesy'             => !empty($row['is_courtesy']),
            'mp_connected'            => !empty($row['mp_connected_at']),
            'mp_connected_at'         => $row['mp_connected_at'] ?? null,
            'mp_preapproval_id'       => $row['mp_preapproval_id'] ?? null,
            'last_payment_method'     => $row['last_payment_method'] ?? null,
            'billing_type'            => $billingType,
            'auto_renews'             => $autoRenews,
            'billing_label'           => $billingLabel,
            'total_paid'              => round((float) ($row['total_paid'] ?? 0), 2),
            'payments_count'          => (int) ($row['payments_count'] ?? 0),
            'appointments_count'      => (int) ($row['appointments_count'] ?? 0),
            'public_url'              => StudioUrl::publicUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains),
            'admin_url'               => StudioUrl::adminUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains),
            'created_at'              => $row['created_at'] ?? null,
            'updated_at'              => $row['updated_at'] ?? null,
        ];
    }

    private function resolveExpirationInput(
        string $period,
        ?string $customExpires,
        ?string $fallback,
        int $daysCount = 15,
        int $bonusTrialDays = 0,
    ): ?string {
        if ($period === 'unlimited') {
            return null;
        }
        if ($period === '15d') {
            return (new DateTimeImmutable('+15 days'))->format('Y-m-d H:i:s');
        }
        if ($period === 'trial' || $period === 'days') {
            $days = max(1, min(365, $daysCount));

            return (new DateTimeImmutable("+{$days} days"))->format('Y-m-d H:i:s');
        }
        if ($period === 'custom') {
            if ($customExpires === null || trim($customExpires) === '') {
                throw new ValidationException(['expires_at' => 'Selecciona la fecha de vencimiento.']);
            }

            return $this->normalizeDateInput($customExpires);
        }

        $months = match ($period) {
            '3m'    => 3,
            '12m'   => 12,
            default => 1,
        };

        $dt = new DateTimeImmutable("+{$months} months");
        if ($bonusTrialDays > 0) {
            $dt = $dt->modify("+{$bonusTrialDays} days");
        }

        return $dt->format('Y-m-d H:i:s');
    }

    private function normalizeDateInput(string $raw): string
    {
        $clean = trim($raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) === 1) {
            $clean .= ' 23:59:59';
        }

        try {
            return (new DateTimeImmutable($clean))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            throw new ValidationException(['expires_at' => 'Formato de fecha inválido (usa AAAA-MM-DD).']);
        }
    }
}
