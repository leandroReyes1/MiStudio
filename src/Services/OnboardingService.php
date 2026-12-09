<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\OnboardingRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\SubscriptionPlanRepository;
use App\Repositories\TenantRepository;
use App\Support\BookingPolicy;
use App\Support\Transaction;
use App\Support\Validator;
use DateTimeImmutable;

/**
 * Onboarding B2B de Estéticas/Estudios en MiStudio conectado con ID (https://id.leanjr.tech):
 *   1. Formulario público: guarda registro local en `pending_payment` (NO crea usuario en ID antes del pago).
 *   2. Pasarela Mercado Pago: Tarjeta recurrente (/preapproval) o Transferencia SPEI (/v1/payments) con external_reference `sub:{id}`.
 *   3. Post-pago / Webhook validado: aprovisiona usuario en ID (`POST /api/v1/users/provision` con Idempotency-Key),
 *      guarda `external_owner_id` (authUserId), activa la estética y muestra enlace al login/panel.
 *   4. SuperAdmin: provisión de cortesía/prueba (`is_trial_or_comped`) y suspensión/reactivación sincronizada con ID.
 */
final class OnboardingService
{
    /** Dominios de prueba o desechables bloqueados en producción para evitar abuso en ID/SMTP. */
    private const BLOCKED_TEST_DOMAINS = [
        'ejemplo-pruebas.com',
        'example.com',
        'example.org',
        'example.net',
        'test.com',
        'testing.com',
        'localhost',
        'invalid',
        'mailinator.com',
        'yopmail.com',
        'guerrillamail.com',
        'tempmail.com',
        '10minutemail.com',
        'sharklasers.com',
        'trashmail.com',
    ];

    public function __construct(
        private readonly OnboardingRepository $registrations,
        private readonly SubscriptionPlanRepository $plans,
        private readonly TenantRepository $tenants,
        private readonly PaymentRepository $payments,
        private readonly IdAuthClient $idAuth,
        private readonly MercadoPagoClient $mp,
        private readonly MailerService $mailer,
        private readonly Transaction $transaction,
        private readonly BookingPolicy $policy,
        private readonly string $appUrl,
        private readonly string $basePath,
        private readonly bool $isDev,
        private readonly string $baseDomain = '',
        private readonly bool $useSubdomains = false,
        private readonly ?TurnstileVerifier $turnstile = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function publicConfig(): array
    {
        $plans = $this->plans->allActive();
        $defaultPlan = $plans[0] ?? null;

        return [
            'mp_public_key'          => $this->mp->publicKey(),
            'subscription_price'     => $defaultPlan !== null ? (float) $defaultPlan['transaction_amount'] : $this->mp->subscriptionPrice(),
            'subscription_plan_name' => 'MiStudio Plus',
            'default_plan_slug'      => $defaultPlan !== null ? (string) $defaultPlan['slug'] : SubscriptionPlanRepository::DEFAULT_PLAN_SLUG,
            'plans'                  => array_map(static fn (array $p): array => [
                'slug'                 => $p['slug'],
                'name'                 => $p['name'],
                'billing_label'        => $p['billing_label'],
                'frequency'            => (int) $p['frequency'],
                'frequency_type'       => $p['frequency_type'],
                'transaction_amount'   => (float) $p['transaction_amount'],
                'trial_days'           => max(0, (int) ($p['trial_days'] ?? 0)),
                'currency_id'          => $p['currency_id'],
                'mercado_pago_plan_id' => $p['mercado_pago_plan_id'],
                'init_point'           => $p['init_point'],
            ], $plans),
            'trial_days'             => $this->plans->getTrialDays(),
            'currency'               => $this->policy->currency,
            'is_sandbox'             => $this->mp->isSandbox(),
            'is_dev'                 => $this->isDev,
            'auth_api_configured'    => $this->idAuth->isConfigured(),
            'turnstile_site_key'     => ($this->turnstile !== null && $this->turnstile->isEnabled()) ? $this->turnstile->siteKey() : null,
            'use_subdomains'         => $this->useSubdomains,
            'base_domain'            => $this->baseDomain,
            'base_public_prefix'     => $this->useSubdomains
                ? (\App\Support\StudioUrl::scheme($this->appUrl) . '://')
                : (rtrim($this->appUrl, '/') . $this->basePath . '/'),
        ];
    }

    /**
     * Paso 1: Valida formulario público y guarda registro local pendiente de pago.
     * Regla clave: NO crea el usuario en ID antes de confirmar el pago en Mercado Pago.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function startRegistration(array $input, ?string $clientIp = null): array
    {
        $this->turnstile?->assertValid(
            is_string($input['turnstile_token'] ?? null) ? $input['turnstile_token'] : null,
            $clientIp,
        );

        $v = new Validator($input);
        $businessName = $v->string('business_name', required: true, min: 2, max: 120);
        $ownerName = $v->string('owner_name', required: true, min: 2, max: 120);
        $ownerEmail = $v->email('owner_email', required: true);
        $rawRecovery = $input['owner_recovery_email'] ?? $input['recovery_email'] ?? $input['recoveryEmail'] ?? null;
        $ownerRecoveryEmail = null;
        if (is_string($rawRecovery) && trim($rawRecovery) !== '') {
            $trimmedRec = strtolower(trim($rawRecovery));
            if (filter_var($trimmedRec, FILTER_VALIDATE_EMAIL) === false || strlen($trimmedRec) > 160) {
                $v->addError('owner_recovery_email', 'Ingresa un correo de recuperación válido.');
            } elseif ($ownerEmail !== null && strtolower($ownerEmail) === $trimmedRec) {
                $v->addError('owner_recovery_email', 'El correo de recuperación debe ser distinto al correo principal.');
            } else {
                $ownerRecoveryEmail = $trimmedRec;
            }
        }
        $ownerPhone = $v->phone('owner_phone', required: true, countryCode: $this->policy->countryCode);

        $isDoubleEmailFlow = array_key_exists('owner_email_confirm', $input) || !array_key_exists('password', $input);

        if (array_key_exists('owner_email_confirm', $input)) {
            $emailConfirm = $v->email('owner_email_confirm', required: true);
            if ($ownerEmail !== null && $emailConfirm !== null && strtolower($ownerEmail) !== strtolower($emailConfirm)) {
                $v->addError('owner_email_confirm', 'Los correos electrónicos no coinciden. Revísalo para recibir tus credenciales.');
            }
        }

        if (array_key_exists('accept_terms', $input) && !filter_var($input['accept_terms'], FILTER_VALIDATE_BOOLEAN)) {
            $v->addError('accept_terms', 'Debes aceptar los términos y la política de privacidad.');
        }

        $password = null;
        if (array_key_exists('password', $input) || array_key_exists('password_confirm', $input)) {
            $password = $v->string('password', required: true, min: 6, max: 100);
            $passwordConfirm = $v->string('password_confirm', required: true, min: 6, max: 100);
            if ($password !== null && $passwordConfirm !== null && $password !== $passwordConfirm) {
                $v->addError('password_confirm', 'Las contraseñas no coinciden.');
            }
        }

        $otpChannel = $v->in('otp_channel', ['email', 'sms', 'whatsapp']) ?? 'email';
        $requestedPlanSlug = is_string($input['plan_slug'] ?? null) ? strtolower(trim((string) $input['plan_slug'])) : '';
        $plan = $requestedPlanSlug !== ''
            ? $this->plans->findBySlug($requestedPlanSlug)
            : $this->plans->findDefault();
        if ($requestedPlanSlug !== '' && $plan === null) {
            $v->addError('plan_slug', 'La modalidad de suscripción seleccionada no es válida.');
        }
        $v->validate();

        $planSlug = $plan !== null ? (string) $plan['slug'] : SubscriptionPlanRepository::DEFAULT_PLAN_SLUG;
        $planAmount = $plan !== null ? (float) $plan['transaction_amount'] : $this->mp->subscriptionPrice();
        $planName = $plan !== null ? (string) $plan['name'] : 'MiStudio Plus - Mensual';

        $slug = $this->generateUniqueSlug((string) $businessName);
        $email = strtolower((string) $ownerEmail);
        $this->assertAllowedEmailDomain($email, 'owner_email');
        if ($ownerRecoveryEmail !== null) {
            $this->assertAllowedEmailDomain($ownerRecoveryEmail, 'owner_recovery_email');
        }
        $acceptedTermsAt = !empty($input['accept_terms']) ? (new DateTimeImmutable('now'))->format('Y-m-d H:i:s') : null;

        // Flujo oficial MiStudio <-> ID: guarda directo en `pending_payment` sin pedir contraseña ni crear usuario en ID todavía.
        if ($isDoubleEmailFlow) {
            $regId = $this->registrations->create([
                'business_name'        => $businessName,
                'slug'                 => $slug,
                'plan_slug'            => $planSlug,
                'owner_name'           => $ownerName,
                'owner_email'          => $email,
                'owner_recovery_email' => $ownerRecoveryEmail,
                'owner_phone'          => $ownerPhone,
                'accepted_terms_at'    => $acceptedTermsAt,
                'password_hash'        => null,
                'otp_code_hash'        => null,
                'otp_channel'          => 'email',
                'otp_expires_at'       => null,
                'amount'               => $planAmount,
                'status'               => 'pending_payment',
            ]);

            return [
                'registration_id' => $regId,
                'slug'            => $slug,
                'plan_slug'       => $planSlug,
                'plan_name'       => $planName,
                'frequency'       => (int) ($plan['frequency'] ?? 1),
                'frequency_type'  => (string) ($plan['frequency_type'] ?? 'months'),
                'business_name'   => $businessName,
                'owner_name'      => $ownerName,
                'owner_email'     => $email,
                'email_verified'  => false,
                'amount'          => $planAmount,
                'status'          => 'pending_payment',
                'urls'            => $this->studioUrls($slug),
            ];
        }

        // Compatibilidad con clientes legados que usan OTP previo
        $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');

        $regId = $this->registrations->create([
            'business_name'        => $businessName,
            'slug'                 => $slug,
            'plan_slug'            => $planSlug,
            'owner_name'           => $ownerName,
            'owner_email'          => $email,
            'owner_recovery_email' => $ownerRecoveryEmail,
            'owner_phone'          => $ownerPhone,
            'accepted_terms_at'    => $acceptedTermsAt,
            'password_hash'        => $password !== null ? password_hash($password, PASSWORD_DEFAULT) : null,
            'otp_code_hash'        => password_hash($otpCode, PASSWORD_DEFAULT),
            'otp_channel'          => $otpChannel,
            'otp_expires_at'       => $expiresAt,
            'amount'               => $planAmount,
            'status'               => 'otp_pending',
        ]);

        $this->mailer->sendOtp($email, (string) $ownerName, $otpCode);

        $response = [
            'registration_id' => $regId,
            'slug'            => $slug,
            'plan_slug'       => $planSlug,
            'plan_name'       => $planName,
            'business_name'   => $businessName,
            'owner_email'     => $email,
            'otp_channel'     => $otpChannel,
            'amount'          => $planAmount,
            'status'          => 'otp_pending',
            'urls'            => $this->studioUrls($slug),
        ];

        if ($this->isDev) {
            $response['dev_otp_code'] = $otpCode;
        }

        return $response;
    }

    /**
     * Verificación OTP (solo para flujo legado si status === 'otp_pending').
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function verifyOtp(int $regId, array $input): array
    {
        $reg = $this->registrations->find($regId) ?? throw new NotFoundException('Registro no encontrado.');
        if ($reg['status'] === 'paid' || !empty($reg['otp_verified_at'])) {
            return $this->status($regId);
        }

        $v = new Validator($input);
        $code = $v->string('code', required: true, min: 4, max: 10);
        $v->validate();

        if (empty($reg['otp_expires_at']) || empty($reg['otp_code_hash'])) {
            throw new ValidationException(['code' => 'Primero solicita el código de verificación a tu correo.']);
        }

        $expiresAt = new DateTimeImmutable((string) $reg['otp_expires_at']);
        if ($expiresAt < new DateTimeImmutable('now')) {
            throw new ValidationException(['code' => 'El código expiró. Solicita uno nuevo.']);
        }

        if (!password_verify(trim((string) $code), (string) $reg['otp_code_hash'])) {
            throw new ValidationException(['code' => 'Código incorrecto. Verifica e intenta de nuevo.']);
        }

        $this->registrations->markOtpVerified($regId);

        return $this->status($regId);
    }

    /** @return array<string, mixed> */
    public function resendOtp(int $regId): array
    {
        $reg = $this->registrations->find($regId) ?? throw new NotFoundException('Registro no encontrado.');
        if ($reg['status'] === 'paid') {
            throw new ConflictException('Este registro ya fue activado.', 'ALREADY_PAID');
        }
        if (!empty($reg['otp_verified_at'])) {
            return ['ok' => true, 'already_verified' => true, 'message' => 'Tu correo ya fue verificado.'];
        }
        $this->assertAllowedEmailDomain((string) $reg['owner_email'], 'owner_email');

        $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');
        $this->registrations->updateOtp($regId, password_hash($otpCode, PASSWORD_DEFAULT), $expiresAt);
        $this->mailer->sendOtp((string) $reg['owner_email'], (string) $reg['owner_name'], $otpCode);

        $res = ['ok' => true, 'message' => 'Te enviamos un código de 6 dígitos a tu correo para verificarlo.'];
        if ($this->isDev) {
            $res['dev_otp_code'] = $otpCode;
        }

        return $res;
    }

    /**
     * Permite cambiar la modalidad de MiStudio Plus (1m / 3m / 12m) antes de completar el pago.
     *
     * @param array<string, mixed> $input { "plan_slug": string }
     * @return array<string, mixed>
     */
    public function selectPlan(int $regId, array $input): array
    {
        $this->requirePayableRegistration($regId);
        $slug = is_string($input['plan_slug'] ?? null) ? strtolower(trim((string) $input['plan_slug'])) : '';
        $plan = $slug !== '' ? $this->plans->findBySlug($slug) : null;
        if ($plan === null) {
            throw new ValidationException(['plan_slug' => 'Selecciona una modalidad válida de MiStudio Plus (1 mes, 3 meses o 1 año).']);
        }

        $this->registrations->updatePlan($regId, (string) $plan['slug'], (float) $plan['transaction_amount']);

        return $this->status($regId);
    }

    /**
     * Paso 2A: Suscripción con tarjeta.
     *  - Producción (APP_USR-): suscripción recurrente con POST /preapproval.
     *  - Sandbox (TEST-): cobro inicial con POST /v1/payments (las apps legacy con credenciales TEST-
     *    responden 404 "Resource not found" al crear /preapproval con card_token_id desde Bricks).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function payWithCardSubscription(int $regId, array $input): array
    {
        $reg = $this->requirePayableRegistration($regId);
        if (is_string($input['plan_slug'] ?? null) && trim((string) $input['plan_slug']) !== '') {
            $this->selectPlan($regId, ['plan_slug' => $input['plan_slug']]);
            $reg = $this->requirePayableRegistration($regId);
        }

        $plan = $this->resolvePlanForRegistration($reg);
        $billingMode = (string) ($input['billing_mode'] ?? 'recurring');
        if (!in_array($billingMode, ['recurring', 'one_time'], true)) {
            $billingMode = 'recurring';
        }

        if ($this->mp->isTestCredentials() || $billingMode === 'one_time') {
            return $this->payWithOneTimeCardCharge($regId, $reg, $plan, $input);
        }

        $v = new Validator($input);
        $cardToken = $v->string('card_token_id', required: true, min: 8, max: 160);
        $payerEmail = $this->safePayerEmail((string) ($v->email('payer_email') ?? $reg['owner_email']), $regId);
        $v->validate();

        $deviceId = self::safeDeviceId($input['device_id'] ?? null);
        $extraHeaders = $deviceId !== null ? ['X-meli-session-id: ' . $deviceId] : [];

        $urls = $this->studioUrls((string) $reg['slug']);
        $backUrl = str_starts_with($urls['login_url'], 'https://')
            ? $urls['login_url']
            : 'https://mistudio.style/' . $reg['slug'] . '/login';

        $preapprovalPayload = [
            'reason'             => (string) $plan['name'] . ' · ' . $reg['business_name'],
            'external_reference' => "sub:{$regId}",
            'payer_email'        => $payerEmail,
            'card_token_id'      => $cardToken,
            'auto_recurring'     => [
                'frequency'          => (int) $plan['frequency'],
                'frequency_type'     => (string) $plan['frequency_type'],
                'transaction_amount' => (float) $plan['transaction_amount'],
                'currency_id'        => (string) $plan['currency_id'],
            ],
            'back_url'           => $backUrl,
            'status'             => 'authorized',
        ];
        if (!empty($plan['mercado_pago_plan_id'])) {
            $preapprovalPayload['preapproval_plan_id'] = (string) $plan['mercado_pago_plan_id'];
        }

        try {
            $mpRes = $this->createPreapprovalWithPlanRecovery(
                $preapprovalPayload,
                $plan,
                $backUrl,
                "onb-sub-{$regId}-" . substr(sha1((string) $cardToken), 0, 12),
                $extraHeaders,
            );
        } catch (AppException $e) {
            $rawMsg = $e->getMessage();
            if (
                str_contains($rawMsg, 'CC_VAL_')
                || stripos($rawMsg, 'validation') !== false
                || stripos($rawMsg, 'rejected') !== false
            ) {
                throw new AppException(
                    'Tu banco no permitió validar el cargo automático con esta tarjeta (común en tarjetas de débito). Puedes pagar con esta misma tarjeta en modo "Pago único" o activar el cargo automático desde Mercado Pago.',
                    422,
                    'RECURRING_CARD_REJECTED',
                    [
                        'init_point' => $plan['init_point'] ?? null,
                        'mp_detail'  => $rawMsg,
                    ],
                );
            }
            throw $e;
        }

        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));
        $preapprovalId = (string) ($mpRes['id'] ?? '');

        $this->payments->record([
            'tenant_id'         => $reg['tenant_id'],
            'kind'              => 'subscription',
            'reference_id'      => $regId,
            'mp_preapproval_id' => $preapprovalId !== '' ? $preapprovalId : null,
            'payment_method'    => 'card_subscription',
            'amount'            => (float) $plan['transaction_amount'],
            'currency'          => (string) $plan['currency_id'],
            'status'            => $mpStatus,
            'raw_payload'       => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        if (in_array($mpStatus, ['authorized', 'approved'], true)) {
            return $this->activateRegistration($regId, null, $preapprovalId !== '' ? $preapprovalId : null);
        }

        $this->registrations->setPaymentPending($regId, [
            'payment_method'    => 'card_subscription',
            'mp_preapproval_id' => $preapprovalId !== '' ? $preapprovalId : null,
        ]);

        return $this->status($regId);
    }

    /**
     * Cobro único con tarjeta (débito o crédito) vía POST /v1/payments.
     * Usado en Sandbox (TEST-) y también en Producción cuando el cliente elige "Pago único con tarjeta"
     * (aceptado por tarjetas de débito mexicanas cuyos bancos bloquean /preapproval con CC_VAL_433).
     * La vigencia se calcula igual (+1, +3 o +12 meses) en activateRegistration().
     *
     * @param array<string, mixed> $reg
     * @param array<string, mixed> $plan
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function payWithOneTimeCardCharge(int $regId, array $reg, array $plan, array $input): array
    {
        $v = new Validator($input);
        $cardToken = $v->string('card_token_id', required: true, min: 8, max: 160);
        $paymentMethodId = $v->string('payment_method_id', required: true, min: 2, max: 50);
        $issuerId = $v->string('issuer_id', max: 40);
        $payerEmail = $this->safePayerEmail((string) ($v->email('payer_email') ?? $reg['owner_email']), $regId);
        $v->validate();

        $deviceId = self::safeDeviceId($input['device_id'] ?? null);
        $extraHeaders = $deviceId !== null ? ['X-meli-session-id: ' . $deviceId] : [];

        $amount = (float) $plan['transaction_amount'];
        [$firstName, $lastName] = self::splitOwnerName((string) ($reg['owner_name'] ?? ''));

        $payer = array_filter([
            'email'      => $payerEmail,
            'first_name' => $firstName,
            'last_name'  => $lastName,
        ], static fn (string $val): bool => $val !== '');

        $additionalInfo = [
            'items' => [[
                'id'          => (string) $plan['slug'],
                'title'       => mb_substr((string) $plan['name'], 0, 120),
                'description' => mb_substr('Membresía MiStudio Plus · ' . (string) $reg['business_name'], 0, 200),
                'category_id' => 'services',
                'quantity'    => 1,
                'unit_price'  => $amount,
            ]],
            'payer' => array_filter([
                'first_name' => $firstName,
                'last_name'  => $lastName,
            ], static fn (string $val): bool => $val !== ''),
        ];
        if (($ip = self::detectClientIp()) !== null) {
            $additionalInfo['ip_address'] = $ip;
        }

        $payload = [
            'transaction_amount'   => $amount,
            'token'                => $cardToken,
            'description'          => (string) $plan['name'] . ' · ' . $reg['business_name'],
            'statement_descriptor' => 'MISTUDIO',
            'installments'         => 1,
            'payment_method_id'    => $paymentMethodId,
            'external_reference'   => "sub:{$regId}",
            'payer'                => $payer,
            'additional_info'      => $additionalInfo,
            'metadata'             => [
                'plan_slug'      => (string) $plan['slug'],
                'frequency'      => (int) $plan['frequency'],
                'frequency_type' => (string) $plan['frequency_type'],
                'billing_mode'   => $this->mp->isTestCredentials() ? 'sandbox_v1_payments' : 'one_time_card',
            ],
        ];
        if ($issuerId !== null && $issuerId !== '') {
            $payload['issuer_id'] = $issuerId;
        }
        if ($this->mp->webhookUrl() !== '' && str_starts_with($this->mp->webhookUrl(), 'https://')) {
            $payload['notification_url'] = $this->mp->webhookUrl();
        }

        $mpRes = $this->mp->createPayment(
            $payload,
            null,
            "onb-pay-{$regId}-" . substr(sha1((string) $cardToken), 0, 12),
            $extraHeaders,
        );

        $mpId = (string) ($mpRes['id'] ?? '');
        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));
        $statusDetail = (string) ($mpRes['status_detail'] ?? '');

        $this->payments->record([
            'tenant_id'      => $reg['tenant_id'],
            'kind'           => 'subscription',
            'reference_id'   => $regId,
            'mp_payment_id'  => $mpId !== '' ? $mpId : null,
            'payment_method' => $this->mp->isTestCredentials() ? 'card_sandbox_payment' : 'card_one_time',
            'amount'         => $amount,
            'currency'       => (string) $plan['currency_id'],
            'status'         => $mpStatus,
            'raw_payload'    => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        error_log(sprintf(
            '[MercadoPago Subscription One-Time] POST /v1/payments sub:%d plan=%s amount=%.2f payer=%s => id=%s status=%s detail=%s',
            $regId,
            (string) $plan['slug'],
            $amount,
            $payerEmail,
            $mpId,
            $mpStatus,
            $statusDetail,
        ));

        if ($mpStatus === 'approved') {
            return $this->activateRegistration(
                $regId,
                $mpId !== '' ? $mpId : null,
                null,
                isset($mpRes['transaction_amount']) ? (float) $mpRes['transaction_amount'] : $amount,
                isset($mpRes['currency_id']) ? (string) $mpRes['currency_id'] : (string) $plan['currency_id'],
            );
        }

        if ($mpStatus === 'rejected' || $mpStatus === 'cancelled') {
            $friendly = match ($statusDetail) {
                'cc_rejected_high_risk'                => 'Mercado Pago rechazó este pago por seguridad. Intenta con otra tarjeta o usa SPEI / CLABE.',
                'cc_rejected_insufficient_amount'      => 'Fondos insuficientes en tu tarjeta. Intenta con otra tarjeta o SPEI.',
                'cc_rejected_bad_filled_security_code' => 'Código de seguridad (CVV) incorrecto. Verifícalo e intenta de nuevo.',
                'cc_rejected_call_for_authorize'       => 'Tu banco requiere autorización para este pago. Autorízalo en tu app bancaria o usa otra tarjeta.',
                'cc_rejected_card_disabled'            => 'Tu tarjeta está desactivada para compras en línea. Actívala en tu app bancaria o usa otra.',
                default                                => 'Tu banco o Mercado Pago rechazó el pago' . ($statusDetail !== '' ? " ({$statusDetail})" : '') . '. Revisa los datos o intenta con otra tarjeta o SPEI.',
            };
            throw new AppException(
                $friendly,
                422,
                'PAYMENT_REJECTED',
                ['mp_status' => $mpStatus, 'status_detail' => $statusDetail, 'payment_id' => $mpId],
            );
        }

        // pending / in_process: queda en validación y se activa por webhook (external_reference sub:{id})
        $this->registrations->setPaymentPending($regId, [
            'payment_method' => 'card_one_time',
            'mp_payment_id'  => $mpId !== '' ? $mpId : null,
        ]);

        return $this->status($regId);
    }

    /**
     * payer.email seguro para Mercado Pago: usa MP_TEST_PAYER_EMAIL si existe y nunca envía
     * el mismo correo de la cuenta colectora (MP lo rechaza). El correo real del dueño
     * permanece intacto en la base de datos de MiStudio.
     */
    private function safePayerEmail(string $candidate, int $regId): string
    {
        $email = $this->mp->resolvePayerEmail($candidate);
        $collector = $this->mp->collectorEmail();

        if ($collector !== '' && strcasecmp($email, $collector) === 0) {
            // Con credenciales TEST- de una cuenta real, MP rechaza dominios @testuser.com ("Payer email forbidden")
            $replacement = "comprador.sandbox.{$regId}@mistudio.style";
            error_log(sprintf(
                '[MercadoPago] payer.email "%s" coincide con la cuenta colectora; se envía "%s" a Mercado Pago (registro %d).',
                $email,
                $replacement,
                $regId,
            ));

            return $replacement;
        }

        return $email;
    }

    /**
     * Paso 2A-bis: Crea una suscripción recurrente oficial en Mercado Pago sin card_token_id
     * para redirigir al checkout de Mercado Pago (init_point), donde MP valida 3DS, saldo en cuenta
     * y tarjetas guardadas con mayor tasa de aprobación en México.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createRecurringCheckout(int $regId, array $input = []): array
    {
        $reg = $this->requirePayableRegistration($regId);
        if (is_string($input['plan_slug'] ?? null) && trim((string) $input['plan_slug']) !== '') {
            $this->selectPlan($regId, ['plan_slug' => $input['plan_slug']]);
            $reg = $this->requirePayableRegistration($regId);
        }

        $plan = $this->resolvePlanForRegistration($reg);
        $payerEmail = $this->safePayerEmail((string) ($reg['owner_email'] ?? ''), $regId);

        $existingTenant = $this->tenants->findBySlug((string) $reg['slug']);
        $trialDays = $existingTenant === null ? max(0, (int) ($plan['trial_days'] ?? 0)) : 0;

        $rootBase = rtrim($this->appUrl !== '' ? $this->appUrl : 'https://mistudio.style', '/');
        if (!str_starts_with($rootBase, 'https://')) {
            $rootBase = 'https://mistudio.style';
        }
        $backUrl = $rootBase . '/?reg_id=' . $regId . '&preapproval_return=1';

        $autoRecurring = [
            'frequency'          => (int) $plan['frequency'],
            'frequency_type'     => (string) $plan['frequency_type'],
            'transaction_amount' => (float) $plan['transaction_amount'],
            'currency_id'        => (string) $plan['currency_id'],
        ];
        if ($trialDays > 0) {
            // Mercado Pago autoriza hoy en $0 y realiza el primer cobro automáticamente al concluir los días de prueba.
            $autoRecurring['start_date'] = (new DateTimeImmutable("+{$trialDays} days"))->format('Y-m-d\TH:i:s.000P');
        }

        $payload = [
            'reason'             => (string) $plan['name'] . ' · ' . $reg['business_name'],
            'external_reference' => "sub:{$regId}",
            'payer_email'        => $payerEmail,
            'auto_recurring'     => $autoRecurring,
            'back_url'           => $backUrl,
            'status'             => 'pending',
        ];

        $mpRes = $this->mp->createPreapproval(
            $payload,
            "onb-mpchk-{$regId}-{$plan['slug']}-" . date('YmdHi'),
        );

        $mpId = (string) ($mpRes['id'] ?? '');
        $initPoint = (string) ($mpRes['init_point'] ?? $mpRes['sandbox_init_point'] ?? '');
        if ($mpId === '' || $initPoint === '') {
            throw new AppException(
                'Mercado Pago no devolvió el enlace de cargo automático. Intenta de nuevo o usa Pago único con tarjeta.',
                502,
                'MP_PREAPPROVAL_INIT_MISSING',
            );
        }

        $this->payments->record([
            'tenant_id'         => $reg['tenant_id'],
            'kind'              => 'subscription',
            'reference_id'      => $regId,
            'mp_preapproval_id' => $mpId,
            'payment_method'    => 'mp_recurring_checkout',
            'amount'            => (float) $plan['transaction_amount'],
            'currency'          => (string) $plan['currency_id'],
            'status'            => strtolower((string) ($mpRes['status'] ?? 'pending')),
            'raw_payload'       => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->registrations->setPaymentPending($regId, [
            'payment_method'    => 'mp_recurring_checkout',
            'mp_preapproval_id' => $mpId,
        ]);

        return [
            'registration_id'   => $regId,
            'mp_preapproval_id' => $mpId,
            'init_point'        => $initPoint,
            'plan_slug'         => (string) $plan['slug'],
            'amount'            => (float) $plan['transaction_amount'],
            'currency_id'       => (string) $plan['currency_id'],
        ];
    }

    /**
     * Verifica el estado del preapproval al regresar desde el checkout oficial de Mercado Pago
     * y activa el estudio de inmediato si ya fue autorizado (sin esperar al webhook).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function syncRecurringCheckout(int $regId, array $input = []): array
    {
        $reg = $this->registrations->find($regId) ?? throw new NotFoundException('Registro no encontrado.');
        if ($reg['status'] === 'paid') {
            return $this->status($regId);
        }

        $preapprovalId = trim((string) ($input['preapproval_id'] ?? $reg['mp_preapproval_id'] ?? ''));
        if ($preapprovalId === '') {
            return $this->status($regId);
        }

        $mpRes = $this->mp->getPreapproval($preapprovalId);
        $extRef = (string) ($mpRes['external_reference'] ?? '');
        if ($extRef !== '' && $extRef !== "sub:{$regId}") {
            throw new AppException('La suscripción consultada no corresponde a este registro.', 409, 'PREAPPROVAL_MISMATCH');
        }

        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));
        $plan = $this->resolvePlanForRegistration($reg);
        $amount = isset($mpRes['auto_recurring']['transaction_amount'])
            ? (float) $mpRes['auto_recurring']['transaction_amount']
            : (float) $plan['transaction_amount'];
        $currency = isset($mpRes['auto_recurring']['currency_id'])
            ? (string) $mpRes['auto_recurring']['currency_id']
            : (string) $plan['currency_id'];

        $this->payments->record([
            'tenant_id'         => $reg['tenant_id'],
            'kind'              => 'subscription',
            'reference_id'      => $regId,
            'mp_preapproval_id' => $preapprovalId,
            'payment_method'    => 'mp_recurring_checkout',
            'amount'            => $amount,
            'currency'          => $currency,
            'status'            => $mpStatus,
            'raw_payload'       => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        if ($mpStatus === 'authorized') {
            return $this->activateRegistration($regId, null, $preapprovalId, $amount, $currency);
        }

        $st = $this->status($regId);
        $st['preapproval_status'] = $mpStatus;

        return $st;
    }

    /**
     * Paso 2A-ter: Activa los X días de prueba gratuita sin cobro hoy para nuevos estudios
     * en modalidad Pago único. El día X+1 sigue activa como día de gracia para pagar; si no paga, se suspende.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function activateFreeTrial(int $regId, array $input = [], ?string $clientIp = null): array
    {
        $this->turnstile?->assertValid(
            is_string($input['turnstile_token'] ?? null) ? $input['turnstile_token'] : null,
            $clientIp,
        );

        $reg = $this->requirePayableRegistration($regId);
        $this->assertAllowedEmailDomain((string) $reg['owner_email'], 'owner_email');

        // 1) Seguridad crítica: NUNCA aprovisionar en ID sin verificación previa de correo (OTP de 6 dígitos)
        if (empty($reg['otp_verified_at'])) {
            throw new AppException(
                'Debes verificar tu correo electrónico con el código de 6 dígitos antes de activar tu prueba gratuita.',
                403,
                'EMAIL_OTP_REQUIRED',
            );
        }

        if (is_string($input['plan_slug'] ?? null) && trim((string) $input['plan_slug']) !== '') {
            $this->selectPlan($regId, ['plan_slug' => $input['plan_slug']]);
            $reg = $this->requirePayableRegistration($regId);
        }

        $plan = $this->resolvePlanForRegistration($reg);
        $trialDays = max(0, (int) ($plan['trial_days'] ?? 0));
        if ($trialDays <= 0) {
            throw new ConflictException('Actualmente no hay días de prueba gratuita activos. Completa tu pago para activar tu estudio.', 'TRIAL_DISABLED');
        }

        $existingTenant = $this->tenants->findBySlug((string) $reg['slug']);
        if ($existingTenant !== null || !empty($reg['tenant_id'])) {
            throw new ConflictException('Los días de prueba gratuita aplican solo para nuevos estudios. Completa tu renovación con tarjeta o SPEI.', 'TRIAL_NEW_ONLY');
        }

        // 2) Evitar abuso: máximo 1 prueba gratuita por correo o número de teléfono
        $ownerEmail = (string) $reg['owner_email'];
        $ownerPhone = (string) ($reg['owner_phone'] ?? '');
        if (
            $this->registrations->hasPriorTrialByEmailOrPhone($ownerEmail, $ownerPhone)
            || $this->tenants->findByOwnerEmail($ownerEmail) !== null
            || ($ownerPhone !== '' && $this->tenants->findByOwnerPhone($ownerPhone) !== null)
        ) {
            throw new ConflictException(
                'Ya se utilizó una prueba gratuita con este correo o teléfono. Completa tu suscripción con tarjeta para continuar.',
                'TRIAL_ALREADY_USED',
            );
        }

        $urls = $this->studioUrls((string) $reg['slug']);
        $expiresAt = (new DateTimeImmutable("+{$trialDays} days"))->format('Y-m-d H:i:s');
        $authUserId = $reg['external_user_id'] !== null ? (string) $reg['external_user_id'] : null;
        $tempPassword = null;

        if ($this->idAuth->isConfigured()) {
            $provPayload = [
                'email'              => (string) $reg['owner_email'],
                'name'               => (string) $reg['owner_name'],
                'role'               => 'admin',
                'sendEmail'          => true,
                'loginUrl'           => $urls['login_url'],
                'passwordChangeMode' => 'recommended',
            ];
            if (!empty($reg['owner_recovery_email'])) {
                $provPayload['recoveryEmail'] = (string) $reg['owner_recovery_email'];
            }
            $trialIdem = "trial-reg-{$regId}-" . substr(sha1(strtolower((string) $reg['owner_email']) . '|' . (string) $reg['slug']), 0, 12);
            $prov = $this->idAuth->provisionUser($provPayload, $trialIdem);
            if (!$prov['ok']) {
                $errMsg = (string) ($prov['data']['error'] ?? $prov['data']['message'] ?? 'Error aprovisionando cuenta en ID.');
                $errCode = (string) ($prov['data']['code'] ?? 'ID_PROVISION_FAILED');
                $isAlreadyExists = $prov['status'] === 409
                    || stripos($errCode, 'EXIST') !== false
                    || stripos($errMsg, 'ya existe') !== false
                    || stripos($errMsg, 'already exists') !== false;
                if (!$isAlreadyExists) {
                    throw new AppException($errMsg, $prov['status'] >= 400 ? $prov['status'] : 502, $errCode);
                }
            } else {
                $authUserId = isset($prov['data']['user']['id']) ? (string) $prov['data']['user']['id'] : $authUserId;
                $rawTmp = $prov['data']['temporaryPassword'] ?? $prov['data']['password'] ?? null;
                if (is_string($rawTmp) && trim($rawTmp) !== '') {
                    $tempPassword = trim($rawTmp);
                }
            }
        }

        $this->transaction->run(function () use ($reg, $regId, $plan, $expiresAt, $authUserId): int {
            $tid = $this->tenants->createTenant([
                'name'                    => $reg['business_name'],
                'slug'                    => $reg['slug'],
                'owner_name'              => $reg['owner_name'],
                'owner_email'             => $reg['owner_email'],
                'owner_phone'             => $reg['owner_phone'],
                'external_owner_id'       => $authUserId,
                'subscription_status'     => 'courtesy',
                'subscription_plan'       => (string) $plan['slug'],
                'subscription_renews_at'  => $expiresAt,
                'subscription_expires_at' => $expiresAt,
                'is_courtesy'             => 1,
                'has_seen_welcome'        => 0,
                'tagline'                 => 'Reserva tu cita en segundos',
                'staff_label'             => 'Especialista',
                'whatsapp_number'         => $reg['owner_phone'],
            ]);

            $this->registrations->setPaymentPending($regId, [
                'payment_method' => 'free_trial',
            ]);
            $this->registrations->markPaid($regId, $tid, null, null);

            return $tid;
        });

        $this->mailer->sendWelcomeStudio(
            (string) $reg['owner_email'],
            (string) $reg['owner_name'],
            (string) $reg['business_name'],
            $urls['admin_url'],
            $urls['public_url'],
            $tempPassword,
            $urls['login_url'],
        );

        return $this->status($regId);
    }

    /**
     * Paso 2B: Pago de suscripción mediante Transferencia SPEI / CLABE (Mercado Pago /v1/payments).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function payWithSpei(int $regId, array $input = []): array
    {
        $reg = $this->requirePayableRegistration($regId);
        if (is_string($input['plan_slug'] ?? null) && trim((string) $input['plan_slug']) !== '') {
            $this->selectPlan($regId, ['plan_slug' => $input['plan_slug']]);
            $reg = $this->requirePayableRegistration($regId);
        }

        $plan = $this->resolvePlanForRegistration($reg);
        $payerEmail = $this->mp->resolvePayerEmail((string) ((new Validator($input))->email('payer_email') ?? $reg['owner_email']));

        $payload = [
            'transaction_amount' => (float) $plan['transaction_amount'],
            'description'        => (string) $plan['name'] . ' · ' . $reg['business_name'],
            'payment_method_id'  => 'clabe',
            'external_reference' => "sub:{$regId}",
            'payer'              => [
                'email'      => $payerEmail,
                'first_name' => (string) $reg['owner_name'],
            ],
        ];
        if ($this->mp->webhookUrl() !== '' && str_starts_with($this->mp->webhookUrl(), 'https://')) {
            $payload['notification_url'] = $this->mp->webhookUrl();
        }

        $mpRes = $this->mp->createPayment($payload, null, "onb-spei-{$regId}-{$plan['slug']}-" . date('YmdHi'));
        $mpId = (string) ($mpRes['id'] ?? '');
        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));
        $txData = is_array($mpRes['point_of_interaction']['transaction_data'] ?? null)
            ? $mpRes['point_of_interaction']['transaction_data']
            : [];
        $txDetails = is_array($mpRes['transaction_details'] ?? null) ? $mpRes['transaction_details'] : [];

        $clabe = (string) ($txData['bank_info']['collector']['account_id'] ?? $txData['ticket_url'] ?? $txDetails['payment_method_reference_id'] ?? '');
        $bank = (string) ($txData['bank_info']['collector']['long_name'] ?? 'STP / Mercado Pago');
        $reference = (string) ($txDetails['payment_method_reference_id'] ?? $mpId);
        $ticketUrl = (string) ($txDetails['external_resource_url'] ?? $txData['ticket_url'] ?? '');

        $this->payments->record([
            'tenant_id'      => $reg['tenant_id'],
            'kind'           => 'subscription',
            'reference_id'   => $regId,
            'mp_payment_id'  => $mpId !== '' ? $mpId : null,
            'payment_method' => 'spei',
            'amount'         => (float) $plan['transaction_amount'],
            'currency'       => (string) $plan['currency_id'],
            'status'         => $mpStatus,
            'raw_payload'    => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        if ($mpStatus === 'approved') {
            return $this->activateRegistration($regId, $mpId !== '' ? $mpId : null, null);
        }

        $this->registrations->setPaymentPending($regId, [
            'payment_method'  => 'spei',
            'mp_payment_id'   => $mpId !== '' ? $mpId : null,
            'spei_clabe'      => $clabe !== '' ? $clabe : null,
            'spei_bank'       => $bank,
            'spei_reference'  => $reference !== '' ? $reference : null,
            'spei_ticket_url' => $ticketUrl !== '' ? $ticketUrl : null,
        ]);

        return $this->status($regId);
    }

    /**
     * Paso 3: Tras validar pago aprobado en Mercado Pago:
     *  - Si ID está configurado, llama `POST /api/v1/users/provision` con `Idempotency-Key` (ID crea la cuenta,
     *    genera contraseña temporal con recommendPasswordChange=true y envía el correo oficial de bienvenida).
     *  - Si ID falla (ej. 502 EMAIL_DELIVERY_FAILED), NO deja negocio huérfano para permitir reintento limpio del webhook.
     *  - Guarda `authUserId` en `tenants.external_owner_id` y activa el negocio.
     *
     * @return array<string, mixed>
     */
    public function activateRegistration(
        int $regId,
        ?string $mpPaymentId = null,
        ?string $mpPreapprovalId = null,
        ?float $paidAmount = null,
        ?string $paidCurrency = null,
    ): array {
        $reg = $this->registrations->find($regId) ?? throw new NotFoundException('Registro no encontrado.');
        $plan = $this->resolvePlanForRegistration($reg);
        $urls = $this->studioUrls((string) $reg['slug']);

        // Validación defensiva de monto y moneda cuando el pago viene de la API de Mercado Pago
        $expectedAmount = max((float) $reg['amount'], (float) ($plan['transaction_amount'] ?? 0));
        if ($mpPaymentId !== null && $mpPaymentId !== '' && $paidAmount === null) {
            throw new AppException('No se recibió el monto validado del pago en Mercado Pago.', 422, 'AMOUNT_MISSING');
        }
        if ($paidAmount !== null && $paidAmount + 0.01 < $expectedAmount) {
            throw new AppException('El monto pagado no coincide con el plan contratado.', 422, 'AMOUNT_MISMATCH');
        }
        if ($paidCurrency !== null && $paidCurrency !== '' && strtoupper($paidCurrency) !== strtoupper((string) $plan['currency_id'])) {
            throw new AppException('La moneda del pago no coincide con la configurada.', 422, 'CURRENCY_MISMATCH');
        }

        // Calcula vigencia exacta (+1 mes, +3 meses o +12 meses):
        // - Estudio NUEVO con días de prueba (trial_days > 0):
        //     * Cargo automático ($0 hoy con start_date a +trial_days): vigencia inicial = +trial_days
        //       (cuando MP cobra el primer mes real al vencer la prueba, el webhook suma el periodo completo).
        //     * Pago único (tarjeta o SPEI): paga hoy su periodo y se regalan +trial_days extra (ej. 1 mes + 15 días).
        // - Renovación de estudio existente: meses normales (sin repetir días de prueba); si aún tiene días vigentes,
        //   se suman a partir de su fecha de corte actual.
        $existingTenant = $this->tenants->findBySlug((string) $reg['slug']);
        $baseExpiry = ($existingTenant !== null && !empty($existingTenant['subscription_expires_at']))
            ? (string) $existingTenant['subscription_expires_at']
            : null;
        $trialDays = $existingTenant === null ? max(0, (int) ($plan['trial_days'] ?? 0)) : 0;
        $isDeferredAutoTrial = $existingTenant === null
            && $trialDays > 0
            && $mpPreapprovalId !== null
            && $mpPreapprovalId !== ''
            && ($mpPaymentId === null || $mpPaymentId === '');

        if ($isDeferredAutoTrial) {
            $expiresAt = (new DateTimeImmutable("+{$trialDays} days"))->format('Y-m-d H:i:s');
        } else {
            $expiresAt = $this->computeExpirationDate($plan, $baseExpiry, $trialDays);
        }

        // Si ya estaba pagado pero el negocio fue suspendido anteriormente, reactivarlo en MiStudio y en ID
        if ($reg['status'] === 'paid' && $reg['tenant_id'] !== null) {
            $tenant = $this->tenants->findById((int) $reg['tenant_id']);
            if ($tenant !== null && !in_array($tenant['subscription_status'], ['active', 'courtesy'], true)) {
                $this->setTenantSubscriptionStatus((int) $tenant['id'], 'active', $expiresAt, (string) $plan['slug']);
            }

            return $this->status($regId);
        }

        $authUserId = $reg['external_user_id'] !== null ? (string) $reg['external_user_id'] : null;
        $sentViaId = false;
        $tempPassword = null;
        $isExistingRenewal = $existingTenant !== null && !empty($existingTenant['external_owner_id']);

        // Aprovisionamiento o reactivación en ID:
        // - Si es renovación de una cuenta existente con external_owner_id, solo reactivamos su cuenta en ID conservando sus credenciales intactas.
        // - Si es un estudio nuevo, aprovisionamos en ID con Idempotency-Key.
        if ($this->idAuth->isConfigured()) {
            if ($isExistingRenewal) {
                $authUserId = (string) $existingTenant['external_owner_id'];
                $resStatus = $this->idAuth->setUserStatus($authUserId, true);
                if (!$resStatus['ok']) {
                    $errMsg = (string) ($resStatus['data']['error'] ?? $resStatus['data']['message'] ?? 'Error reactivando tu cuenta en ID.');
                    throw new AppException($errMsg, $resStatus['status'] >= 400 ? $resStatus['status'] : 502, 'ID_REACTIVATE_FAILED');
                }
            } else {
                $eventId = $mpPaymentId ?? $mpPreapprovalId ?? ("reg-{$regId}-" . substr(sha1(strtolower((string) $reg['owner_email']) . '|' . (string) $reg['slug']), 0, 12));
                $provPayload = [
                    'email'              => (string) $reg['owner_email'],
                    'name'               => (string) $reg['owner_name'],
                    'role'               => 'admin',
                    'sendEmail'          => true,
                    'loginUrl'           => $urls['login_url'],
                    'passwordChangeMode' => 'recommended',
                ];
                if (!empty($reg['owner_recovery_email'])) {
                    $provPayload['recoveryEmail'] = (string) $reg['owner_recovery_email'];
                }
                $prov = $this->idAuth->provisionUser($provPayload, "mp-payment-{$eventId}");

                if (!$prov['ok']) {
                    $errMsg = (string) ($prov['data']['error'] ?? $prov['data']['message'] ?? 'Error aprovisionando cuenta en ID.');
                    $errCode = (string) ($prov['data']['code'] ?? 'ID_PROVISION_FAILED');
                    $isAlreadyExists = $prov['status'] === 409
                        || stripos($errCode, 'EXIST') !== false
                        || stripos($errMsg, 'ya existe') !== false
                        || stripos($errMsg, 'already exists') !== false;

                    if ($isAlreadyExists) {
                        // El pago ya fue aprobado y el usuario ya existe en ID: continúa activando el estudio
                        // para que inicie sesión con sus credenciales existentes de ID (AuthController lo vincula por correo).
                        error_log(sprintf(
                            '[OnboardingService] Usuario "%s" ya existía en ID (HTTP %d); activando estudio "%s" con su cuenta ID existente.',
                            (string) $reg['owner_email'],
                            (int) $prov['status'],
                            (string) $reg['slug'],
                        ));
                    } else {
                        throw new AppException($errMsg, $prov['status'] >= 400 ? $prov['status'] : 502, $errCode);
                    }
                } else {
                    $authUserId = isset($prov['data']['user']['id']) ? (string) $prov['data']['user']['id'] : $authUserId;
                    $sentViaId = !empty($prov['data']['emailSent']);
                    $rawTmp = $prov['data']['temporaryPassword'] ?? $prov['data']['password'] ?? null;
                    if (is_string($rawTmp) && trim($rawTmp) !== '') {
                        $tempPassword = trim($rawTmp);
                    }
                }
            }
        }

        $this->transaction->run(function () use ($reg, $regId, $plan, $expiresAt, $mpPaymentId, $mpPreapprovalId, $authUserId): int {
            $existing = $this->tenants->findBySlug((string) $reg['slug']);
            if ($existing !== null) {
                $tid = (int) $existing['id'];
                $this->tenants->updateSubscriptionStatus($tid, 'active', $expiresAt, $expiresAt, (string) $plan['slug']);
                $this->tenants->updateIsCourtesy($tid, false);
                $this->tenants->clearTrialReminder($tid);
                $this->tenants->clearRenewalReminders($tid);
                if ($authUserId !== null && $authUserId !== '') {
                    $this->tenants->setExternalOwnerId($tid, $authUserId);
                }
            } else {
                $tid = $this->tenants->createTenant([
                    'name'                    => $reg['business_name'],
                    'slug'                    => $reg['slug'],
                    'owner_name'              => $reg['owner_name'],
                    'owner_email'             => $reg['owner_email'],
                    'owner_phone'             => $reg['owner_phone'],
                    'external_owner_id'       => $authUserId,
                    'subscription_status'     => 'active',
                    'subscription_plan'       => (string) $plan['slug'],
                    'subscription_renews_at'  => $expiresAt,
                    'subscription_expires_at' => $expiresAt,
                    'is_courtesy'             => 0,
                    'has_seen_welcome'        => 0,
                    'tagline'                 => 'Reserva tu cita en segundos',
                    'staff_label'             => 'Especialista',
                    'whatsapp_number'         => $reg['owner_phone'],
                ]);
            }

            $this->registrations->markPaid($regId, $tid, $mpPaymentId, $mpPreapprovalId);

            return $tid;
        });

        // Envía siempre el correo oficial de bienvenida y credenciales de MiStudio vía SMTP (contacto@mistudio.style),
        // incluyendo la contraseña temporal cuando ID la devolvió.
        $this->mailer->sendWelcomeStudio(
            (string) $reg['owner_email'],
            (string) $reg['owner_name'],
            (string) $reg['business_name'],
            $urls['admin_url'],
            $urls['public_url'],
            $tempPassword,
            $urls['login_url'],
        );

        return $this->status($regId);
    }

    /**
     * Permite a un dueño con membresía cancelada o vencida reanudar su misma cuenta:
     * valida sus credenciales existentes y lo envía directo al paso de pago sin perder datos.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function startRenewal(array $input): array
    {
        $v = new Validator($input);
        $email = $v->email('email', required: true);
        $password = $v->string('password', required: true, min: 4, max: 120);
        $v->validate();

        $emailLower = strtolower(trim((string) $email));
        $tenant = $this->tenants->findByOwnerEmail($emailLower);
        if ($tenant === null) {
            throw new ValidationException(['email' => 'No encontramos ningún estudio registrado con este correo.']);
        }

        $sub = \App\Support\TenantSubscription::evaluate($tenant);
        if ($sub['reason'] === 'suspended') {
            $wasExpired = false;
            if (!empty($tenant['subscription_expires_at'])) {
                try {
                    $wasExpired = new DateTimeImmutable((string) $tenant['subscription_expires_at']) < new DateTimeImmutable('now');
                } catch (\Throwable) {
                }
            }
            if (!$wasExpired) {
                throw new ConflictException(
                    'Tu cuenta fue suspendida por administración. Escribe a contacto@mistudio.style para aclararlo.',
                    'ACCOUNT_SUSPENDED',
                );
            }
        }
        $isCourtesy = ((string) ($tenant['subscription_status'] ?? '') === 'courtesy') || !empty($tenant['is_courtesy']);
        $latestPreapprovalId = $this->tenants->findLatestPreapprovalId((int) $tenant['id']);
        $hasActiveAutoRenew = $latestPreapprovalId !== null && $latestPreapprovalId !== '' && !$isCourtesy && empty($sub['in_grace_period']);
        if ($sub['allowed'] && $hasActiveAutoRenew) {
            throw new ConflictException(
                'Tu membresía ya está activa con cobro automático. Puedes iniciar sesión directamente en tu Panel Administrativo.',
                'ALREADY_ACTIVE',
            );
        }

        // Verifica contraseña contra ID (si estaba deshabilitada por cancelación, la valida de forma segura sin dejarla abierta antes del pago)
        if ($this->idAuth->isConfigured()) {
            $extId = trim((string) ($tenant['external_owner_id'] ?? ''));
            $loginRes = $this->idAuth->login($emailLower, (string) $password);
            if (!$loginRes['ok'] && $extId !== '' && in_array($loginRes['status'], [401, 403], true)) {
                $tempEnabled = $this->idAuth->setUserStatus($extId, true);
                if ($tempEnabled['ok']) {
                    $loginRes = $this->idAuth->login($emailLower, (string) $password);
                    // Vuelve a deshabilitar hasta que se complete el pago
                    $this->idAuth->setUserStatus($extId, false);
                }
            }
            if (!$loginRes['ok']) {
                throw new ValidationException(['password' => 'Correo o contraseña incorrectos. Usa las credenciales con las que entrabas a tu estudio.']);
            }
        }

        $requestedPlanSlug = is_string($input['plan_slug'] ?? null) ? strtolower(trim((string) $input['plan_slug'])) : '';
        $plan = $requestedPlanSlug !== ''
            ? $this->plans->findBySlug($requestedPlanSlug)
            : $this->plans->findDefault();
        $planSlug = $plan !== null ? (string) $plan['slug'] : SubscriptionPlanRepository::DEFAULT_PLAN_SLUG;
        $planAmount = $plan !== null ? (float) $plan['transaction_amount'] : $this->mp->subscriptionPrice();
        $planName = $plan !== null ? (string) $plan['name'] : 'MiStudio Plus - Mensual';

        $regId = $this->registrations->create([
            'business_name'        => (string) $tenant['name'],
            'slug'                 => (string) $tenant['slug'],
            'plan_slug'            => $planSlug,
            'owner_name'           => (string) ($tenant['owner_name'] ?: $tenant['name']),
            'owner_email'          => $emailLower,
            'owner_recovery_email' => null,
            'owner_phone'          => (string) ($tenant['owner_phone'] ?: $tenant['whatsapp_number'] ?: '0000000000'),
            'accepted_terms_at'    => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            'password_hash'        => null,
            'otp_code_hash'        => null,
            'otp_channel'          => 'email',
            'otp_expires_at'       => null,
            'amount'               => $planAmount,
            'status'               => 'pending_payment',
        ]);

        return [
            'registration_id' => $regId,
            'is_renewal'      => true,
            'slug'            => (string) $tenant['slug'],
            'plan_slug'       => $planSlug,
            'plan_name'       => $planName,
            'frequency'       => (int) ($plan['frequency'] ?? 1),
            'frequency_type'  => (string) ($plan['frequency_type'] ?? 'months'),
            'business_name'   => (string) $tenant['name'],
            'owner_name'      => (string) ($tenant['owner_name'] ?: $tenant['name']),
            'owner_email'     => $emailLower,
            'amount'          => $planAmount,
            'status'          => 'pending_payment',
            'urls'            => $this->studioUrls((string) $tenant['slug']),
        ];
    }

    /**
     * Permite al dueño de un estudio cancelar su propia membresía desde su Panel Administrativo.
     * Cancela el cobro recurrente en Mercado Pago, marca el estudio como `cancelled` y revoca sesiones en ID.
     * Sus datos se conservan intactos por si decide reanudar pagando de nuevo.
     *
     * @return array<string, mixed>
     */
    public function cancelOwnSubscription(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Estudio no encontrado.');

        $mpCancelled = false;
        $mpNote = null;
        $preapprovalId = $this->tenants->findLatestPreapprovalId($tenantId);
        if ($preapprovalId !== null && $preapprovalId !== '') {
            try {
                $mpRes = $this->mp->cancelPreapproval($preapprovalId);
                $mpCancelled = true;
                $this->payments->updateStatusByPreapprovalId(
                    $preapprovalId,
                    'cancelled',
                    (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                );
            } catch (AppException $e) {
                $mpNote = $e->getMessage();
            }
        }

        $this->setTenantSubscriptionStatus($tenantId, 'cancelled');

        return [
            'cancelled'    => true,
            'mp_cancelled' => $mpCancelled,
            'mp_note'      => $mpNote,
            'renew_url'    => 'https://mistudio.style/?renew=1',
        ];
    }

    /**
     * Suspende la estética asociada a una suscripción cuando falla renovación, se cancela o hay contracargo,
     * revocando todas las sesiones activas en ID al instante.
     */
    public function suspendByRegistration(int $regId): bool
    {
        $reg = $this->registrations->find($regId);
        if ($reg === null || $reg['tenant_id'] === null) {
            return false;
        }

        $this->setTenantSubscriptionStatus((int) $reg['tenant_id'], 'suspended');

        return true;
    }

    /**
     * SuperAdmin: activa o suspende una estética y sincroniza `isActive` con ID (revocando sesiones al suspender).
     *
     * @return array<string, mixed>
     */
    public function updateSubscriptionStatusBySuperAdmin(int $tenantId, array $input, ?string $serviceKey): array
    {
        $this->requireSuperAdminKey($serviceKey);

        $v = new Validator($input);
        $status = $v->in('status', ['active', 'courtesy', 'suspended', 'past_due', 'cancelled'], required: true);
        $expiresAt = $v->string('expires_at', max: 30);
        $v->validate();

        return $this->setTenantSubscriptionStatus($tenantId, (string) $status, $expiresAt);
    }

    /** @return array<string, mixed> */
    public function setTenantSubscriptionStatus(int $tenantId, string $status, ?string $renewsAt = null, ?string $planSlug = null): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Negocio no encontrado.');
        $previousStatus = (string) ($tenant['subscription_status'] ?? '');
        $this->tenants->updateSubscriptionStatus($tenantId, $status, $renewsAt, $renewsAt, $planSlug);

        $isActive = in_array($status, ['active', 'courtesy'], true);
        $idSynced = false;

        $ownerEmailLower = strtolower(trim((string) ($tenant['owner_email'] ?? '')));
        $rawAdmins = (string) ($_ENV['SUPERADMIN_EMAILS'] ?? getenv('SUPERADMIN_EMAILS') ?: '');
        $superAdminEmails = array_filter(array_map(static fn (string $e): string => strtolower(trim($e)), explode(',', $rawAdmins)));
        $isProtectedSuperAdmin = $ownerEmailLower !== '' && in_array($ownerEmailLower, $superAdminEmails, true);

        if ($this->idAuth->isConfigured() && !empty($tenant['external_owner_id']) && ($isActive || !$isProtectedSuperAdmin)) {
            $res = $this->idAuth->setUserStatus((string) $tenant['external_owner_id'], $isActive);
            if (!$res['ok']) {
                throw new AppException(
                    (string) ($res['data']['error'] ?? 'No se pudo sincronizar el estado del usuario en ID.'),
                    $res['status'] >= 400 ? $res['status'] : 502,
                    'ID_STATUS_SYNC_FAILED',
                );
            }
            $idSynced = true;
        }

        // Notificación por correo al dueño cuando su membresía pasa a estado cancelado
        $ownerEmail = trim((string) ($tenant['owner_email'] ?? ''));
        if ($status === 'cancelled' && $previousStatus !== 'cancelled' && $ownerEmail !== '' && filter_var($ownerEmail, FILTER_VALIDATE_EMAIL) !== false) {
            try {
                $this->mailer->sendMembershipCancelled(
                    $ownerEmail,
                    (string) ($tenant['owner_name'] ?: $tenant['name']),
                    (string) $tenant['name'],
                    'https://mistudio.style/?renew=1',
                );
            } catch (\Throwable $e) {
                error_log('[OnboardingService] No se pudo enviar correo de cancelación: ' . $e->getMessage());
            }
        }

        return [
            'tenant_id'           => $tenantId,
            'slug'                => $tenant['slug'],
            'subscription_status' => $status,
            'id_active'           => $isActive,
            'id_synced'           => $idSynced,
        ];
    }

    /**
     * SuperAdmin: Provisión de cuenta cortesía / prueba (`is_trial_or_comped: true`) sin pasar por Mercado Pago.
     * Llama exactamente al mismo `ID POST /api/v1/users/provision` con `idempotencyKey: "comped-{tenantId}"`.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function provisionCourtesy(array $input, ?string $serviceKey): array
    {
        $this->requireSuperAdminKey($serviceKey);

        return $this->provisionCourtesyInternal($input);
    }

    /**
     * Provisión interna de cortesía/alta manual ya autenticada por SuperAdminAuthMiddleware.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function provisionCourtesyInternal(array $input): array
    {

        $v = new Validator($input);
        $businessName = $v->string('business_name', required: true, min: 2, max: 120);
        $ownerName = $v->string('owner_name', required: true, min: 2, max: 120);
        $ownerEmail = $v->email('owner_email', required: true);
        $ownerPhone = $v->phone('owner_phone', countryCode: $this->policy->countryCode);
        $externalUserId = $v->string('external_user_id', max: 120);
        $expiresAt = $v->string('expires_at', max: 30);
        $v->validate();

        $slug = $this->generateUniqueSlug((string) $businessName);
        $email = strtolower((string) $ownerEmail);
        $urls = $this->studioUrls($slug);

        $tenantId = $this->tenants->createTenant([
            'name'                   => $businessName,
            'slug'                   => $slug,
            'owner_name'             => $ownerName,
            'owner_email'            => $email,
            'owner_phone'            => $ownerPhone,
            'external_owner_id'      => $externalUserId,
            'subscription_status'    => 'courtesy',
            'subscription_plan'      => 'courtesy',
            'subscription_renews_at' => $expiresAt,
            'is_courtesy'            => 1,
            'has_seen_welcome'       => 0,
            'tagline'                => 'Reserva tu cita en segundos',
            'staff_label'            => 'Especialista',
            'whatsapp_number'        => $ownerPhone,
        ]);

        $sentViaId = false;
        if ($this->idAuth->isConfigured() && ($externalUserId === null || $externalUserId === '')) {
            $provPayload = [
                'email'              => $email,
                'name'               => (string) $ownerName,
                'role'               => 'admin',
                'sendEmail'          => true,
                'loginUrl'           => $urls['login_url'],
                'passwordChangeMode' => 'recommended',
            ];
            $rawRec = $input['recovery_email'] ?? $input['recoveryEmail'] ?? $input['owner_recovery_email'] ?? null;
            if (is_string($rawRec) && filter_var(trim($rawRec), FILTER_VALIDATE_EMAIL) !== false) {
                $provPayload['recoveryEmail'] = strtolower(trim($rawRec));
            }
            $compedIdem = "comped-{$tenantId}-" . substr(sha1(strtolower($email) . '|' . $slug), 0, 12);
            $prov = $this->idAuth->provisionUser($provPayload, $compedIdem);

            if (!$prov['ok']) {
                $errMsg = (string) ($prov['data']['error'] ?? 'No se pudo aprovisionar la cuenta de cortesía en ID.');
                $errCode = (string) ($prov['data']['code'] ?? 'ID_PROVISION_FAILED');
                $isAlreadyExists = $prov['status'] === 409
                    || stripos($errCode, 'EXIST') !== false
                    || stripos($errMsg, 'ya existe') !== false
                    || stripos($errMsg, 'already exists') !== false;

                if ($isAlreadyExists) {
                    error_log(sprintf(
                        '[OnboardingService] Usuario de cortesía "%s" ya existía en ID; estudio "%s" activo con sus credenciales existentes.',
                        $email,
                        $slug,
                    ));
                } else {
                    // Limpia el estudio recién insertado para no dejar suscriptores huérfanos en estado suspendido
                    try {
                        $this->tenants->deleteById($tenantId);
                    } catch (\Throwable) {
                        $this->tenants->updateSubscriptionStatus($tenantId, 'suspended');
                    }
                    throw new AppException(
                        $errMsg,
                        $prov['status'] >= 400 ? $prov['status'] : 502,
                        $errCode,
                    );
                }
            } else {
                if (!empty($prov['data']['user']['id'])) {
                    $externalUserId = (string) $prov['data']['user']['id'];
                    $this->tenants->setExternalOwnerId($tenantId, $externalUserId);
                }
                $sentViaId = !empty($prov['data']['emailSent']);
                $rawTmp = $prov['data']['temporaryPassword'] ?? $prov['data']['password'] ?? null;
                if (is_string($rawTmp) && trim($rawTmp) !== '') {
                    $tempPassword = trim($rawTmp);
                }
            }
        }

        $this->mailer->sendWelcomeStudio(
            $email,
            (string) $ownerName,
            (string) $businessName,
            $urls['admin_url'],
            $urls['public_url'],
            $tempPassword ?? null,
            $urls['login_url'],
        );

        return [
            'status'             => 'courtesy_active',
            'is_courtesy'        => true,
            'is_trial_or_comped' => true,
            'expires_at'         => $expiresAt,
            'tenant_id'          => $tenantId,
            'auth_user_id'       => $externalUserId,
            'email_sent_via_id'  => $sentViaId,
            'slug'               => $slug,
            'login_url'          => $urls['login_url'],
            'admin_url'          => $urls['admin_url'],
            'public_url'         => $urls['public_url'],
            'message'            => $sentViaId
                ? 'Cuenta de cortesía activada y credenciales enviadas al correo desde MiStudio.'
                : 'Cuenta de cortesía activada sin muro de pago. Ya puedes ingresar directo a tu Panel Administrativo.',
        ];
    }

    /**
     * Soporte desde MiStudio Control: reenvía credenciales de acceso al dueño del estudio,
     * regenerando una contraseña temporal (o disparando restablecimiento en ID) sin tocar ningún dato del negocio.
     *
     * @return array<string, mixed>
     */
    public function resendStudioCredentials(int $tenantId): array
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Estudio no encontrado.');
        $email = strtolower(trim((string) ($tenant['owner_email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException(['owner_email' => 'Este estudio no tiene un correo válido configurado.']);
        }

        $ownerName = trim((string) ($tenant['owner_name'] ?: $tenant['name']));
        $businessName = (string) $tenant['name'];
        $urls = $this->studioUrls((string) $tenant['slug']);
        $forgotUrl = rtrim($urls['public_url'], '/') . '/forgot-password';
        $extUserId = trim((string) ($tenant['external_owner_id'] ?? ''));

        $tempPassword = null;
        $mode = 'reset_link';

        if ($this->idAuth->isConfigured()) {
            // 1) Si aún no tenía usuario en ID, intentar aprovisionarlo para obtener contraseña temporal
            if ($extUserId === '') {
                $prov = $this->idAuth->provisionUser([
                    'email'              => $email,
                    'name'               => $ownerName,
                    'role'               => 'admin',
                    'sendEmail'          => true,
                    'loginUrl'           => $urls['login_url'],
                    'passwordChangeMode' => 'recommended',
                ], "resend-{$tenantId}-" . date('YmdHis'));

                if ($prov['ok']) {
                    if (!empty($prov['data']['user']['id'])) {
                        $extUserId = (string) $prov['data']['user']['id'];
                        $this->tenants->setExternalOwnerId($tenantId, $extUserId);
                    }
                    $rawTmp = $prov['data']['temporaryPassword'] ?? $prov['data']['password'] ?? null;
                    if (is_string($rawTmp) && trim($rawTmp) !== '') {
                        $tempPassword = trim($rawTmp);
                        $mode = 'temporary_password';
                    }
                }
            }

            // 2) Si ya existe en ID y aún no tenemos contraseña temporal, intentar regenerarla vía /users/{id}/reset-password
            if ($tempPassword === null && $extUserId !== '') {
                $resetRes = $this->idAuth->resetUserTemporaryPassword($extUserId, $urls['login_url']);
                if ($resetRes['ok']) {
                    $rawTmp = $resetRes['data']['temporaryPassword'] ?? $resetRes['data']['password'] ?? null;
                    if (is_string($rawTmp) && trim($rawTmp) !== '') {
                        $tempPassword = trim($rawTmp);
                    }
                    $mode = 'temporary_password';
                }
            }

            // 3) Respaldo universal de ID: disparar /auth/forgot-password para que ID genere token de cambio seguro
            if ($tempPassword === null) {
                $this->idAuth->forgotPassword($email);
                $mode = 'reset_link';
            }
        }

        // Siempre envía también nuestro correo oficial SMTP (contacto@mistudio.style) con las credenciales / enlace
        $this->mailer->sendCredentialsReset(
            $email,
            $ownerName,
            $businessName,
            $urls['login_url'],
            $tempPassword,
            $forgotUrl,
        );

        return [
            'ok'         => true,
            'email'      => $email,
            'mode'       => $mode,
            'has_temp'   => $tempPassword !== null,
            'message'    => $tempPassword !== null
                ? "Se generó una nueva contraseña temporal y se enviaron las credenciales a {$email}."
                : "Se envió el correo de credenciales y restablecimiento de contraseña a {$email}.",
        ];
    }

    /**
     * Intenta eliminar o desactivar en ID al dueño de un estudio al borrarlo desde Control
     * (nunca toca correos protegidos en SUPERADMIN_EMAILS).
     *
     * @param array<string, mixed> $tenant
     */
    public function removeStudioOwnerInId(array $tenant): bool
    {
        $extUserId = trim((string) ($tenant['external_owner_id'] ?? ''));
        if (!$this->idAuth->isConfigured() || $extUserId === '') {
            return false;
        }

        $ownerEmailLower = strtolower(trim((string) ($tenant['owner_email'] ?? '')));
        $rawAdmins = (string) ($_ENV['SUPERADMIN_EMAILS'] ?? getenv('SUPERADMIN_EMAILS') ?: '');
        $superAdminEmails = array_filter(array_map(static fn (string $e): string => strtolower(trim($e)), explode(',', $rawAdmins)));
        if ($ownerEmailLower !== '' && in_array($ownerEmailLower, $superAdminEmails, true)) {
            return false;
        }

        $del = $this->idAuth->deleteUser($extUserId);
        if ($del['ok']) {
            return true;
        }

        $dis = $this->idAuth->setUserStatus($extUserId, false);

        return $dis['ok'];
    }

    /** @return array<string, mixed> */
    public function status(int $regId): array
    {
        $reg = $this->registrations->find($regId) ?? throw new NotFoundException('Registro no encontrado.');
        $plan = $this->resolvePlanForRegistration($reg);
        $urls = $this->studioUrls((string) $reg['slug']);
        $idActive = $this->idAuth->isConfigured();
        $tenant = $reg['tenant_id'] !== null ? $this->tenants->findById((int) $reg['tenant_id']) : null;

        return [
            'registration_id'         => $reg['id'],
            'business_name'           => $reg['business_name'],
            'slug'                    => $reg['slug'],
            'plan_slug'               => (string) $plan['slug'],
            'plan_name'               => (string) $plan['name'],
            'billing_label'           => (string) $plan['billing_label'],
            'frequency'               => (int) $plan['frequency'],
            'frequency_type'          => (string) $plan['frequency_type'],
            'mercado_pago_plan_id'    => $plan['mercado_pago_plan_id'] ?? null,
            'init_point'              => $plan['init_point'] ?? null,
            'owner_name'              => $reg['owner_name'],
            'owner_email'             => $reg['owner_email'],
            'email_verified'          => !empty($reg['otp_verified_at']),
            'status'                  => $reg['status'],
            'amount'                  => $reg['amount'],
            'payment_method'          => $reg['payment_method'],
            'payment_id'              => $reg['mp_payment_id'] ?? null,
            'mp_payment_id'           => $reg['mp_payment_id'] ?? null,
            'mp_preapproval_id'       => $reg['mp_preapproval_id'] ?? null,
            'tenant_id'               => $reg['tenant_id'],
            'subscription_expires_at' => $tenant['subscription_expires_at'] ?? $tenant['subscription_renews_at'] ?? null,
            'spei'                    => $reg['payment_method'] === 'spei' ? [
                'clabe'      => $reg['spei_clabe'],
                'bank'       => $reg['spei_bank'],
                'reference'  => $reg['spei_reference'],
                'ticket_url' => $reg['spei_ticket_url'],
            ] : null,
            'welcome_email_sent'      => $reg['welcome_email_sent_at'] !== null,
            'auth_via_id'             => $idActive,
            'login_url'               => $urls['login_url'],
            'admin_url'               => $urls['admin_url'],
            'entry_url'               => $idActive ? $urls['login_url'] : $urls['admin_url'],
            'public_url'              => $urls['public_url'],
            'redirect_message'        => $reg['status'] === 'paid'
                ? ($idActive
                    ? '¡Tu pago fue validado! Enviamos a tu correo tu contraseña temporal de acceso seguro desde MiStudio. Inicia sesión para entrar a tu Panel Administrativo.'
                    : '¡Tu pago fue validado! Ya eres miembro oficial de MiStudio. También enviamos el enlace a tu correo. Ingresa ahora a tu Panel Administrativo.')
                : null,
        ];
    }

    /**
     * Crea la suscripción en Mercado Pago. Si falla y el `preapproval_plan_id` guardado ya no existe para el
     * MP_ACCESS_TOKEN activo (p. ej. tras cambiar de aplicación/credenciales), lo registra en logs,
     * regenera el plan con POST /preapproval_plan, lo guarda en BD y reintenta UNA sola vez.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $plan
     * @return array<string, mixed>
     */
    private function createPreapprovalWithPlanRecovery(array $payload, array $plan, string $backUrl, string $idempotencyKey, array $extraHeaders = []): array
    {
        try {
            return $this->mp->createPreapproval($payload, $idempotencyKey, $extraHeaders);
        } catch (AppException $e) {
            $planId = (string) ($payload['preapproval_plan_id'] ?? '');
            if ($e->errorCode() !== 'MP_API_ERROR' || $planId === '' || $this->mpPlanExists($planId)) {
                throw $e;
            }

            error_log(sprintf(
                '[MercadoPago] preapproval_plan_id "%s" (%s) no existe para el MP_ACCESS_TOKEN activo. Regenerando plan y reintentando.',
                $planId,
                (string) $plan['slug'],
            ));

            $created = $this->mp->createPreapprovalPlan([
                'reason'         => (string) $plan['name'],
                'auto_recurring' => [
                    'frequency'          => (int) $plan['frequency'],
                    'frequency_type'     => (string) $plan['frequency_type'],
                    'transaction_amount' => (float) $plan['transaction_amount'],
                    'currency_id'        => (string) $plan['currency_id'],
                ],
                'back_url'       => $backUrl,
            ], 'mistudio-plan-' . $plan['slug'] . '-' . date('YmdHis'));

            $newPlanId = (string) ($created['id'] ?? '');
            if ($newPlanId === '') {
                error_log('[MercadoPago] No se pudo regenerar el plan ' . $plan['slug'] . '. Respuesta: ' . json_encode($created));
                throw $e;
            }

            $this->plans->saveMercadoPagoPlan((int) $plan['id'], $newPlanId, isset($created['init_point']) ? (string) $created['init_point'] : null);
            error_log(sprintf('[MercadoPago] Plan %s regenerado: %s -> %s', (string) $plan['slug'], $planId, $newPlanId));

            $payload['preapproval_plan_id'] = $newPlanId;

            return $this->mp->createPreapproval($payload, $idempotencyKey . '-r');
        }
    }

    private function mpPlanExists(string $planId): bool
    {
        try {
            $res = $this->mp->getPreapprovalPlan($planId);

            return !empty($res['id']);
        } catch (AppException $e) {
            $mpStatus = (int) ($e->details()['mp_status'] ?? 0);
            $msg = strtolower($e->getMessage());

            // Solo se considera inexistente ante 404 / "not found"; otros errores no disparan regeneración.
            return !($mpStatus === 404 || str_contains($msg, 'not found') || str_contains($msg, 'not_found'));
        }
    }

    /**
     * @param array<string, mixed> $reg
     * @return array<string, mixed>
     */
    private function resolvePlanForRegistration(array $reg): array
    {
        $slug = (string) ($reg['plan_slug'] ?? SubscriptionPlanRepository::DEFAULT_PLAN_SLUG);
        $plan = $this->plans->findBySlug($slug) ?? $this->plans->findDefault();
        if ($plan !== null) {
            return $plan;
        }

        return [
            'slug'                 => SubscriptionPlanRepository::DEFAULT_PLAN_SLUG,
            'name'                 => 'MiStudio Plus - Mensual',
            'billing_label'        => '1 Mes',
            'frequency'            => 1,
            'frequency_type'       => 'months',
            'transaction_amount'   => (float) ($reg['amount'] ?? $this->mp->subscriptionPrice()),
            'currency_id'          => $this->policy->currency,
            'mercado_pago_plan_id' => null,
            'init_point'           => null,
        ];
    }

    /**
     * @param array<string, mixed> $plan
     * @param string|null          $baseDate      Fecha de corte actual (ej. fin de cortesía); si es futura, la suscripción corre desde ahí.
     * @param int                  $bonusTrialDays Días de prueba extra (solo en primera suscripción Pago único / SPEI).
     */
    private function computeExpirationDate(array $plan, ?string $baseDate = null, int $bonusTrialDays = 0): string
    {
        $freq = max(1, (int) ($plan['frequency'] ?? 1));
        $unit = ((string) ($plan['frequency_type'] ?? 'months')) === 'days' ? 'days' : 'months';

        $start = new DateTimeImmutable('now');
        if ($baseDate !== null && trim($baseDate) !== '') {
            try {
                $parsed = new DateTimeImmutable($baseDate);
                if ($parsed > $start) {
                    $start = $parsed;
                }
            } catch (\Throwable) {
            }
        }

        $end = $start->modify("+{$freq} {$unit}");
        if ($bonusTrialDays > 0) {
            $end = $end->modify("+{$bonusTrialDays} days");
        }

        return $end->format('Y-m-d H:i:s');
    }

    /** @return array<string, mixed> */
    private function requirePayableRegistration(int $regId): array
    {
        $reg = $this->registrations->find($regId) ?? throw new NotFoundException('Registro no encontrado.');
        if ($reg['status'] === 'otp_pending') {
            throw new ConflictException('Primero verifica tu código OTP antes de continuar al pago.', 'OTP_REQUIRED');
        }
        if ($reg['status'] === 'paid') {
            throw new ConflictException('Esta suscripción ya fue pagada y activada.', 'ALREADY_PAID');
        }

        return $reg;
    }

    /** Bloquea dominios de prueba/desechables en producción para impedir cuentas fantasma en ID. */
    private function assertAllowedEmailDomain(string $email, string $field = 'owner_email'): void
    {
        if ($this->isDev) {
            return;
        }
        $at = strrpos($email, '@');
        $domain = $at !== false ? strtolower(trim(substr($email, $at + 1))) : '';
        if ($domain === '' || in_array($domain, self::BLOCKED_TEST_DOMAINS, true) || str_ends_with($domain, '.test') || str_ends_with($domain, '.invalid') || str_ends_with($domain, '.local')) {
            throw new ValidationException([
                $field => 'Usa un correo electrónico real y válido para registrar tu estudio.',
            ]);
        }
    }

    private function requireSuperAdminKey(?string $serviceKey): void
    {
        if (!$this->isDev && !$this->idAuth->verifyServiceKey($serviceKey)) {
            throw new AppException('Clave de servicio inválida.', 401, 'INVALID_SERVICE_KEY');
        }
        if ($serviceKey !== null && $serviceKey !== '' && !$this->idAuth->verifyServiceKey($serviceKey)) {
            throw new AppException('Clave de servicio inválida.', 401, 'INVALID_SERVICE_KEY');
        }
    }

    private function generateUniqueSlug(string $name): string
    {
        $clean = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name;
        $base = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $clean), '-'));
        $base = substr($base !== '' ? $base : 'estudio', 0, 50);

        $candidate = in_array($base, \App\Middlewares\MockTenantMiddleware::RESERVED_ROOT_SEGMENTS, true)
            ? substr($base, 0, 43) . '-studio'
            : $base;
        $i = 2;
        while (
            in_array($candidate, \App\Middlewares\MockTenantMiddleware::RESERVED_ROOT_SEGMENTS, true)
            || $this->tenants->findBySlug($candidate) !== null
        ) {
            $candidate = substr($base, 0, 46) . '-' . $i;
            $i++;
        }

        return $candidate;
    }

    /** @return array{public_url: string, admin_url: string, login_url: string} */
    private function studioUrls(string $slug): array
    {
        return [
            'public_url' => \App\Support\StudioUrl::publicUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains),
            'admin_url'  => \App\Support\StudioUrl::adminUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains),
            'login_url'  => \App\Support\StudioUrl::loginUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains),
        ];
    }

    private static function safeDeviceId(mixed $raw): ?string
    {
        if (!is_scalar($raw)) {
            return null;
        }
        $clean = preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string) $raw) ?? '';

        return $clean !== '' ? substr($clean, 0, 200) : null;
    }

    /** @return array{0: string, 1: string} */
    private static function splitOwnerName(string $fullName): array
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $fullName));
        if ($clean === '') {
            return ['', ''];
        }
        $parts = explode(' ', $clean, 2);

        return [$parts[0], $parts[1] ?? $parts[0]];
    }

    private static function detectClientIp(): ?string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            $raw = trim((string) ($_SERVER[$key] ?? ''));
            if ($raw === '') {
                continue;
            }
            $ip = trim(explode(',', $raw)[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }

        return null;
    }
}
