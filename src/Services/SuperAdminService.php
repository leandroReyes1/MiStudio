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
        $period = $v->in('period', ['15d', '1m', '3m', '12m', 'custom', 'unlimited']) ?? '15d';
        $customExpires = $v->string('expires_at', max: 30);
        $v->validate();

        $expiresAt = $this->resolveExpirationInput($period, $customExpires, null);
        $planSlug = match ($period) {
            '15d'   => $status === 'courtesy' ? 'courtesy' : 'mistudio-plus-1m',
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
            } elseif ($expiresAt !== null) {
                $this->tenants->updateSubscriptionStatus($tenantId, 'courtesy', $expiresAt, $expiresAt, 'courtesy');
            }
        }

        return $created + [
            'subscription_status' => $status,
            'subscription_plan'   => $planSlug,
            'expires_at'          => $expiresAt,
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
        $extendMonths = isset($input['extend_months']) && $input['extend_months'] !== '' && $input['extend_months'] !== null
            ? (int) $input['extend_months']
            : null;
        $customExpires = $v->string('expires_at', max: 30);
        $v->validate();

        if ($extendMonths !== null && ($extendMonths < 1 || $extendMonths > 36)) {
            throw new ValidationException(['extend_months' => 'Los meses a extender deben estar entre 1 y 36.']);
        }

        $currentExpiry = $tenant['subscription_expires_at'] ?: ($tenant['subscription_renews_at'] ?: null);
        $nextExpiry = null;

        if ($extendMonths !== null) {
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
            $nextExpiry = $base->modify("+{$extendMonths} months")->format('Y-m-d H:i:s');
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
        } elseif ($status === 'active') {
            $this->tenants->updateIsCourtesy($tenantId, false);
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
     * Actualiza los precios de los 3 planes globales de MiStudio Plus y los sincroniza con Mercado Pago.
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

            if ($id <= 0 || $this->plans->findById($id) === null) {
                throw new ValidationException(["plans.{$idx}.id" => 'Plan no encontrado.']);
            }
            if ($amount < 1.0 || $amount > 100000.0) {
                throw new ValidationException(["plans.{$idx}.transaction_amount" => 'El precio debe estar entre $1 y $100,000 MXN.']);
            }

            $this->plans->updateAmount($id, $amount);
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

    private function resolveExpirationInput(string $period, ?string $customExpires, ?string $fallback): ?string
    {
        if ($period === 'unlimited') {
            return null;
        }
        if ($period === '15d') {
            return (new DateTimeImmutable('+15 days'))->format('Y-m-d H:i:s');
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

        return (new DateTimeImmutable("+{$months} months"))->format('Y-m-d H:i:s');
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
