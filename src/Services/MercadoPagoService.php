<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AppointmentRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\SubscriptionPlanRepository;
use App\Repositories\TenantRepository;
use App\Support\Crypto;
use App\Support\Validator;
use DateTimeImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Orquestador de Mercado Pago:
 *  1. Vinculación OAuth Marketplace por estética (tokens encriptados AES-256-GCM)
 *  2. Cobros de anticipos de citas y pedidos usando las credenciales OAuth de cada estética (con marketplace_fee opcional)
 *  3. Webhook unificado POST /api/mp/webhooks para suscripciones, anticipos y pedidos
 */
final class MercadoPagoService
{
    public function __construct(
        private readonly MercadoPagoClient $mp,
        private readonly TenantRepository $tenants,
        private readonly AppointmentRepository $appointments,
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
        private readonly SubscriptionPlanRepository $plans,
        private readonly OnboardingService $onboarding,
        private readonly IdAuthClient $idAuth,
        private readonly NotificationService $notifications,
        private readonly Crypto $crypto,
        private readonly string $jwtSecret,
        private readonly string $appUrl,
        private readonly string $basePath,
        private readonly bool $isDev,
        private readonly string $baseDomain = '',
        private readonly bool $useSubdomains = false,
    ) {
    }

    /**
     * Sincroniza las 3 modalidades activas de MiStudio Plus en `subscription_plans` contra
     * `POST https://api.mercadopago.com/preapproval_plan` (o `PUT /preapproval_plan/{id}` si ya existen)
     * usando el MP_ACCESS_TOKEN activo en .env, guardando `mercado_pago_plan_id` e `init_point`.
     *
     * @param array<string, mixed> $input { "force_create"?: bool, "back_url"?: string, "simulate"?: bool }
     * @return array<string, mixed>
     */
    public function syncPlans(array $input = [], ?string $serviceKey = null): array
    {
        if (!$this->isDev && !$this->idAuth->verifyServiceKey($serviceKey)) {
            throw new AppException('Clave de servicio inválida.', 401, 'INVALID_SERVICE_KEY');
        }
        if ($serviceKey !== null && $serviceKey !== '' && !$this->idAuth->verifyServiceKey($serviceKey)) {
            throw new AppException('Clave de servicio inválida.', 401, 'INVALID_SERVICE_KEY');
        }

        return $this->syncPlansInternal($input);
    }

    /**
     * Sincronización interna ya autenticada por SuperAdminAuthMiddleware.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function syncPlansInternal(array $input = []): array
    {

        $activePlans = $this->plans->allActive();
        $forceCreate = !empty($input['force_create']);
        $simulate = $this->isDev && !empty($input['simulate']);

        $rawBackUrl = is_string($input['back_url'] ?? null) ? trim((string) $input['back_url']) : '';
        if ($rawBackUrl === '') {
            $candidate = rtrim($this->appUrl, '/') . $this->basePath . '/';
            $rawBackUrl = str_starts_with($candidate, 'https://') ? $candidate : 'https://mistudio.style/';
        }

        $synced = [];
        foreach ($activePlans as $plan) {
            $payload = [
                'reason'         => (string) $plan['name'],
                'auto_recurring' => [
                    'frequency'          => (int) $plan['frequency'],
                    'frequency_type'     => (string) $plan['frequency_type'],
                    'transaction_amount' => (float) $plan['transaction_amount'],
                    'currency_id'        => (string) $plan['currency_id'],
                ],
                'back_url'       => $rawBackUrl,
            ];

            if ($simulate) {
                $mpPlanId = 'mp-plan-sim-' . $plan['slug'];
                $initPoint = 'https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_plan_id=' . rawurlencode($mpPlanId);
                $action = 'simulated';
            } else {
                $existingId = (string) ($plan['mercado_pago_plan_id'] ?? '');
                if ($existingId !== '' && !$forceCreate) {
                    $mpRes = $this->mp->updatePreapprovalPlan($existingId, $payload);
                    $action = 'updated';
                } else {
                    $mpRes = $this->mp->createPreapprovalPlan(
                        $payload,
                        'mistudio-plan-' . $plan['slug'] . '-' . date('YmdHis'),
                    );
                    $action = 'created';
                }

                $mpPlanId = (string) ($mpRes['id'] ?? $existingId);
                $initPoint = isset($mpRes['init_point']) ? (string) $mpRes['init_point'] : ($plan['init_point'] ?? null);
                if ($mpPlanId === '') {
                    throw new AppException('Mercado Pago no devolvió un ID de plan válido para ' . $plan['slug'], 502, 'MP_INVALID_RESPONSE');
                }
            }

            $this->plans->saveMercadoPagoPlan((int) $plan['id'], $mpPlanId, $initPoint);

            $synced[] = [
                'slug'                 => $plan['slug'],
                'name'                 => $plan['name'],
                'billing_label'        => $plan['billing_label'],
                'frequency'            => (int) $plan['frequency'],
                'frequency_type'       => (string) $plan['frequency_type'],
                'transaction_amount'   => (float) $plan['transaction_amount'],
                'currency_id'          => (string) $plan['currency_id'],
                'mercado_pago_plan_id' => $mpPlanId,
                'init_point'           => $initPoint,
                'action'               => $action,
            ];
        }

        return [
            'synced_count' => count($synced),
            'is_sandbox'   => $this->mp->isSandbox(),
            'plans'        => $synced,
        ];
    }

    /** Genera la URL de autorización OAuth de Mercado Pago con state firmado (JWT 15 min). */
    public function oauthAuthorizeUrl(int $tenantId): string
    {
        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Negocio no encontrado.');
        $state = JWT::encode([
            'tenant_id' => (int) $tenant['id'],
            'slug'      => $tenant['slug'],
            'purpose'   => 'mp_oauth',
            'iat'       => time(),
            'exp'       => time() + 900,
        ], $this->jwtKey(), 'HS256');

        return $this->mp->buildOAuthUrl($state);
    }

    /**
     * Callback OAuth GET /api/mp/oauth/callback?code=...&state=...
     * Guarda tokens encriptados en tenants y devuelve la URL de retorno al Panel Admin.
     *
     * @return array{tenant_id: int, slug: string, redirect_url: string}
     */
    public function handleOAuthCallback(string $code, string $state): array
    {
        if ($code === '' || $state === '') {
            throw new ValidationException(['code' => 'Faltan parámetros OAuth (code/state).']);
        }

        try {
            $decoded = JWT::decode($state, new Key($this->jwtKey(), 'HS256'));
        } catch (\Throwable) {
            throw new AppException('El enlace de vinculación expiró o no es válido. Intenta de nuevo.', 400, 'INVALID_OAUTH_STATE');
        }

        $tenantId = (int) ($decoded->tenant_id ?? 0);
        if ($tenantId <= 0 || ($decoded->purpose ?? '') !== 'mp_oauth') {
            throw new AppException('Estado OAuth inválido.', 400, 'INVALID_OAUTH_STATE');
        }

        $tenant = $this->tenants->findById($tenantId) ?? throw new NotFoundException('Negocio no encontrado.');
        $tokenRes = $this->mp->exchangeOAuthCode($code);

        $accessToken = (string) ($tokenRes['access_token'] ?? '');
        $refreshToken = (string) ($tokenRes['refresh_token'] ?? '');
        $publicKey = (string) ($tokenRes['public_key'] ?? '');
        $mpUserId = isset($tokenRes['user_id']) ? (string) $tokenRes['user_id'] : null;
        $expiresIn = (int) ($tokenRes['expires_in'] ?? 15552000);
        $expiresAt = (new DateTimeImmutable("+{$expiresIn} seconds"))->format('Y-m-d H:i:s');

        $this->tenants->saveMpOAuth($tenantId, [
            'mp_user_id'           => $mpUserId,
            'mp_public_key'        => $publicKey !== '' ? $publicKey : null,
            'mp_access_token_enc'  => $this->crypto->encrypt($accessToken),
            'mp_refresh_token_enc' => $this->crypto->encrypt($refreshToken),
            'mp_token_expires_at'  => $expiresAt,
        ]);

        $redirect = \App\Support\StudioUrl::adminUrl((string) $tenant['slug'], $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains) . '?mp_connected=1#settings';

        return [
            'tenant_id'    => $tenantId,
            'slug'         => (string) $tenant['slug'],
            'redirect_url' => $redirect,
        ];
    }

    /** Vinculación manual/sandbox directa para pruebas o configuración asistida en desarrollo. @param array<string, mixed> $input */
    public function connectManualDev(int $tenantId, array $input): array
    {
        if (!$this->isDev) {
            throw new AppException('Solo disponible en desarrollo. Usa el botón oficial OAuth.', 403, 'FORBIDDEN');
        }

        $v = new Validator($input);
        $publicKey = $v->string('mp_public_key', required: true, min: 10, max: 160);
        $accessToken = $v->string('mp_access_token', required: true, min: 10, max: 300);
        $refreshToken = $v->string('mp_refresh_token', max: 300);
        $userId = $v->string('mp_user_id', max: 64) ?? 'dev-collector';
        $v->validate();

        $this->tenants->saveMpOAuth($tenantId, [
            'mp_user_id'           => $userId,
            'mp_public_key'        => $publicKey,
            'mp_access_token_enc'  => $this->crypto->encrypt($accessToken),
            'mp_refresh_token_enc' => $this->crypto->encrypt($refreshToken),
            'mp_token_expires_at'  => (new DateTimeImmutable('+180 days'))->format('Y-m-d H:i:s'),
        ]);

        return ['connected' => true, 'mp_public_key' => $publicKey, 'mp_user_id' => $userId];
    }

    public function disconnectOAuth(int $tenantId): void
    {
        $this->tenants->disconnectMpOAuth($tenantId);
    }

    /**
     * Cobra anticipo o monto total de una cita usando las credenciales OAuth de ESA estética.
     *
     * @param array<string, mixed> $input token, payment_method_id, issuer_id?, installments?, payer_email
     * @return array<string, mixed>
     */
    public function payAppointmentDeposit(int $tenantId, int $appointmentId, array $input): array
    {
        $appt = $this->appointments->find($tenantId, $appointmentId)
            ?? throw new NotFoundException('La cita no existe.');

        if (($appt['payment_status'] ?? 'unpaid') === 'paid') {
            throw new ConflictException('Esta cita ya fue pagada.', 'ALREADY_PAID');
        }
        if (in_array($appt['status'], ['cancelled', 'no_show', 'completed'], true)) {
            throw new ConflictException('Esta cita ya no admite pagos en línea.', 'INVALID_STATUS');
        }

        $creds = $this->requireStudioAccessToken($tenantId);

        $v = new Validator($input);
        $token = $v->string('token', required: true, min: 6, max: 160);
        $paymentMethodId = $v->string('payment_method_id', required: true, min: 2, max: 50);
        $installments = $v->int('installments', min: 1, max: 12) ?? 1;
        $issuerId = $v->string('issuer_id', max: 40);
        $payerEmail = $v->email('payer_email', required: true);
        $paymentMode = $v->in('payment_mode', ['deposit', 'full']) ?? 'deposit';
        $v->validate();

        $totalPrice = round((float) ($appt['total_price'] ?? 0), 2);
        $deposit = round((float) ($appt['deposit_amount'] ?? 0), 2);
        $isFullPayment = ($paymentMode === 'full') || $deposit <= 0 || $deposit >= $totalPrice;
        $amount = $isFullPayment ? $totalPrice : $deposit;
        $feePct = $this->mp->marketplaceFeePct();
        $fee = $feePct > 0 ? round($amount * ($feePct / 100), 2) : 0.0;

        $payload = [
            'transaction_amount' => $amount,
            'token'              => $token,
            'description'        => sprintf(
                '%s cita %s · %s',
                $isFullPayment ? 'Pago completo' : 'Anticipo',
                $appt['service_name'] ?? 'Servicio',
                $creds['name'],
            ),
            'installments'       => $installments,
            'payment_method_id'  => $paymentMethodId,
            'external_reference' => "appt:{$tenantId}:{$appointmentId}",
            'payer'              => ['email' => $this->mp->resolvePayerEmail((string) $payerEmail)],
        ];
        if ($issuerId !== null) {
            $payload['issuer_id'] = $issuerId;
        }
        if ($fee > 0) {
            $payload['application_fee'] = $fee;
        }
        if ($this->mp->webhookUrl() !== '' && str_starts_with($this->mp->webhookUrl(), 'https://')) {
            $payload['notification_url'] = $this->mp->webhookUrl();
        }

        $mpRes = $this->mp->createPayment($payload, $creds['access_token'], "appt-{$tenantId}-{$appointmentId}-" . substr(sha1((string) $token), 0, 10));
        $mpId = (string) ($mpRes['id'] ?? '');
        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));

        $this->payments->record([
            'tenant_id'       => $tenantId,
            'kind'            => 'appointment_deposit',
            'reference_id'    => $appointmentId,
            'mp_payment_id'   => $mpId !== '' ? $mpId : null,
            'payment_method'  => $paymentMethodId,
            'amount'          => $amount,
            'marketplace_fee' => $fee,
            'status'          => $mpStatus,
            'raw_payload'     => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        if ($mpStatus === 'approved') {
            $this->confirmPaidAppointment($tenantId, $appointmentId, $mpId, $amount);
        } else {
            $this->appointments->updatePayment($tenantId, $appointmentId, 'pending', $amount, $mpId !== '' ? $mpId : null);
        }

        return [
            'payment_id'     => $mpId,
            'status'         => $mpStatus,
            'status_detail'  => $mpRes['status_detail'] ?? null,
            'amount'         => $amount,
            'payment_mode'   => $isFullPayment ? 'full' : 'deposit',
            'is_full_paid'   => $isFullPayment,
            'appointment'    => $this->appointments->find($tenantId, $appointmentId),
        ];
    }

    /**
     * Cobra un pedido de productos usando las credenciales OAuth de ESA estética.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function payProductOrder(int $tenantId, int $orderId, array $input): array
    {
        $order = $this->orders->find($tenantId, $orderId)
            ?? throw new NotFoundException('El pedido no existe.');

        if ($order['payment_status'] === 'paid') {
            throw new ConflictException('Este pedido ya fue pagado.', 'ALREADY_PAID');
        }
        if ($order['status'] === 'cancelled') {
            throw new ConflictException('No puedes pagar un pedido cancelado.', 'INVALID_STATUS');
        }

        $creds = $this->requireStudioAccessToken($tenantId);

        $v = new Validator($input);
        $token = $v->string('token', required: true, min: 6, max: 160);
        $paymentMethodId = $v->string('payment_method_id', required: true, min: 2, max: 50);
        $installments = $v->int('installments', min: 1, max: 12) ?? 1;
        $issuerId = $v->string('issuer_id', max: 40);
        $payerEmail = $v->email('payer_email', required: true);
        $v->validate();

        $amount = (float) $order['total_amount'];
        $feePct = $this->mp->marketplaceFeePct();
        $fee = $feePct > 0 ? round($amount * ($feePct / 100), 2) : 0.0;

        $payload = [
            'transaction_amount' => $amount,
            'token'              => $token,
            'description'        => sprintf('Pedido %s · %s', $order['order_code'], $creds['name']),
            'installments'       => $installments,
            'payment_method_id'  => $paymentMethodId,
            'external_reference' => "order:{$tenantId}:{$orderId}",
            'payer'              => ['email' => $this->mp->resolvePayerEmail((string) $payerEmail)],
        ];
        if ($issuerId !== null) {
            $payload['issuer_id'] = $issuerId;
        }
        if ($fee > 0) {
            $payload['application_fee'] = $fee;
        }
        if ($this->mp->webhookUrl() !== '' && str_starts_with($this->mp->webhookUrl(), 'https://')) {
            $payload['notification_url'] = $this->mp->webhookUrl();
        }

        $mpRes = $this->mp->createPayment($payload, $creds['access_token'], "ord-{$tenantId}-{$orderId}-" . substr(sha1((string) $token), 0, 10));
        $mpId = (string) ($mpRes['id'] ?? '');
        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));

        $this->payments->record([
            'tenant_id'       => $tenantId,
            'kind'            => 'product_order',
            'reference_id'    => $orderId,
            'mp_payment_id'   => $mpId !== '' ? $mpId : null,
            'payment_method'  => $paymentMethodId,
            'amount'          => $amount,
            'marketplace_fee' => $fee,
            'status'          => $mpStatus,
            'raw_payload'     => (string) json_encode($mpRes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        if ($mpStatus === 'approved') {
            $this->orders->markPaidOnline($tenantId, $orderId, $mpId);
        }

        return [
            'payment_id'    => $mpId,
            'status'        => $mpStatus,
            'status_detail' => $mpRes['status_detail'] ?? null,
            'amount'        => $amount,
            'order'         => $this->orders->find($tenantId, $orderId),
        ];
    }

    /**
     * Webhook unificado POST /api/mp/webhooks.
     * Maneja pagos de suscripción (sub:{id}), anticipos de citas (appt:{tid}:{id}) y pedidos (order:{tid}:{id}).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function handleWebhook(array $payload, array $query, ?string $xSignature, ?string $xRequestId): array
    {
        $type = strtolower((string) ($payload['type'] ?? $query['type'] ?? $payload['topic'] ?? $query['topic'] ?? 'payment'));
        $dataId = (string) ($payload['data']['id'] ?? $query['data.id'] ?? $query['id'] ?? $payload['id'] ?? '');

        if ($dataId !== '' && !$this->mp->verifyWebhookSignature($xSignature, $xRequestId, $dataId)) {
            throw new AppException('Firma de webhook inválida.', 401, 'INVALID_WEBHOOK_SIGNATURE');
        }

        // Modo simulación controlado únicamente en entorno de desarrollo/pruebas automatizadas
        if ($this->isDev && !empty($payload['simulate'])) {
            $status = strtolower((string) ($payload['status'] ?? 'approved'));
            $extRef = (string) ($payload['external_reference'] ?? '');
            $mpId = $dataId !== '' ? $dataId : ('sim-' . time());

            return $this->applyPaymentEvent($extRef, $status, $mpId, $type === 'subscription_preapproval' ? $mpId : null, $payload);
        }

        if ($dataId === '') {
            return ['received' => true, 'ignored' => true];
        }

        $resource = [];
        if (str_contains($type, 'preapproval')) {
            $resource = $this->mp->getPreapproval($dataId);
            $status = strtolower((string) ($resource['status'] ?? 'pending'));
            $extRef = (string) ($resource['external_reference'] ?? '');

            return $this->applyPaymentEvent($extRef, $status, null, $dataId, $resource);
        }

        // Para pagos (puede pertenecer a plataforma o a una estética OAuth registrada en payment_transactions)
        $tx = $this->payments->findByMpPaymentId($dataId);
        $accessToken = null;
        if ($tx !== null && $tx['tenant_id'] !== null && $tx['kind'] !== 'subscription') {
            $creds = $this->tenants->findMpCredentials((int) $tx['tenant_id']);
            if ($creds !== null && !empty($creds['mp_access_token_enc'])) {
                $accessToken = $this->crypto->decrypt((string) $creds['mp_access_token_enc']);
            }
        }

        $resource = $this->mp->getPayment($dataId, $accessToken);
        $status = strtolower((string) ($resource['status'] ?? 'pending'));
        $extRef = (string) ($resource['external_reference'] ?? '');

        return $this->applyPaymentEvent($extRef, $status, $dataId, null, $resource);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function applyPaymentEvent(string $externalRef, string $status, ?string $mpPaymentId, ?string $mpPreapprovalId, array $raw): array
    {
        $rawJson = (string) json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($mpPaymentId !== null) {
            $this->payments->updateStatusByMpPaymentId($mpPaymentId, $status, $rawJson);
        }
        if ($mpPreapprovalId !== null) {
            $this->payments->updateStatusByPreapprovalId($mpPreapprovalId, $status, $rawJson);
        }

        $isApproved = in_array($status, ['approved', 'authorized'], true);
        $isRevoked = in_array($status, ['cancelled', 'paused', 'refunded', 'charged_back'], true);

        if ($externalRef === '') {
            return ['received' => true, 'status' => $status, 'activated' => false];
        }

        if ($isRevoked && preg_match('/^sub:(\d+)$/', $externalRef, $m)) {
            $suspended = $this->onboarding->suspendByRegistration((int) $m[1]);

            return ['received' => true, 'kind' => 'subscription', 'status' => $status, 'suspended' => $suspended];
        }

        if (!$isApproved) {
            return ['received' => true, 'status' => $status, 'activated' => false];
        }

        if (preg_match('/^sub:(\d+)$/', $externalRef, $m)) {
            $paidAmount = isset($raw['transaction_amount'])
                ? (float) $raw['transaction_amount']
                : (isset($raw['auto_recurring']['transaction_amount']) ? (float) $raw['auto_recurring']['transaction_amount'] : null);
            $paidCurrency = isset($raw['currency_id'])
                ? (string) $raw['currency_id']
                : (isset($raw['auto_recurring']['currency_id']) ? (string) $raw['auto_recurring']['currency_id'] : null);

            $res = $this->onboarding->activateRegistration((int) $m[1], $mpPaymentId, $mpPreapprovalId, $paidAmount, $paidCurrency);

            return ['received' => true, 'kind' => 'subscription', 'activated' => true, 'data' => $res];
        }

        if (preg_match('/^appt:(\d+):(\d+)$/', $externalRef, $m)) {
            $paidAmt = isset($raw['transaction_amount']) ? (float) $raw['transaction_amount'] : null;
            $this->confirmPaidAppointment((int) $m[1], (int) $m[2], $mpPaymentId, $paidAmt);

            return ['received' => true, 'kind' => 'appointment_deposit', 'activated' => true];
        }

        if (preg_match('/^order:(\d+):(\d+)$/', $externalRef, $m)) {
            $this->orders->markPaidOnline((int) $m[1], (int) $m[2], $mpPaymentId);

            return ['received' => true, 'kind' => 'product_order', 'activated' => true];
        }

        return ['received' => true, 'status' => $status, 'activated' => false];
    }

    private function confirmPaidAppointment(int $tenantId, int $appointmentId, ?string $mpPaymentId, ?float $paidAmount = null): void
    {
        $appt = $this->appointments->find($tenantId, $appointmentId);
        if ($appt === null) {
            return;
        }
        $amount = ($paidAmount !== null && $paidAmount > 0)
            ? round($paidAmount, 2)
            : (float) ($appt['deposit_amount'] > 0 ? $appt['deposit_amount'] : $appt['total_price']);
        $this->appointments->updatePayment($tenantId, $appointmentId, 'paid', $amount, $mpPaymentId);
        if ($appt['status'] === 'pending') {
            $this->appointments->updateStatus($tenantId, $appointmentId, 'confirmed');
            $updated = $this->appointments->find($tenantId, $appointmentId);
            if ($updated !== null) {
                $this->notifications->notifyConfirmed($tenantId, $updated);
            }
        }
    }

    /** @return array{access_token: string, public_key: string, name: string, deposit_enabled: bool, deposit_percent: int} */
    private function requireStudioAccessToken(int $tenantId): array
    {
        $creds = $this->tenants->findMpCredentials($tenantId);
        if ($creds === null || empty($creds['mp_access_token_enc'])) {
            throw new ConflictException('Este estudio aún no ha conectado su cuenta de Mercado Pago.', 'MP_NOT_CONNECTED');
        }

        $accessToken = $this->crypto->decrypt((string) $creds['mp_access_token_enc']);
        if ($accessToken === null || $accessToken === '') {
            throw new AppException('No se pudieron descifrar las credenciales de Mercado Pago del estudio.', 500, 'MP_DECRYPT_ERROR');
        }

        // Refresco automático si el token expira en menos de 24 horas y hay refresh_token
        if (!empty($creds['mp_token_expires_at']) && !empty($creds['mp_refresh_token_enc'])) {
            $exp = new DateTimeImmutable((string) $creds['mp_token_expires_at']);
            if ($exp < new DateTimeImmutable('+24 hours')) {
                $refresh = $this->crypto->decrypt((string) $creds['mp_refresh_token_enc']);
                if ($refresh !== null && $refresh !== '') {
                    try {
                        $refreshed = $this->mp->refreshOAuthToken($refresh);
                        if (!empty($refreshed['access_token'])) {
                            $accessToken = (string) $refreshed['access_token'];
                            $expiresIn = (int) ($refreshed['expires_in'] ?? 15552000);
                            $this->tenants->saveMpOAuth($tenantId, [
                                'mp_user_id'           => $creds['mp_user_id'],
                                'mp_public_key'        => (string) ($refreshed['public_key'] ?? $creds['mp_public_key']),
                                'mp_access_token_enc'  => $this->crypto->encrypt($accessToken),
                                'mp_refresh_token_enc' => $this->crypto->encrypt((string) ($refreshed['refresh_token'] ?? $refresh)),
                                'mp_token_expires_at'  => (new DateTimeImmutable("+{$expiresIn} seconds"))->format('Y-m-d H:i:s'),
                            ]);
                        }
                    } catch (\Throwable) {
                        // Conserva el token vigente si el refresco falla temporalmente
                    }
                }
            }
        }

        return [
            'access_token'    => $accessToken,
            'public_key'      => (string) ($creds['mp_public_key'] ?? ''),
            'name'            => (string) ($creds['name'] ?? 'Estudio'),
            'deposit_enabled' => (bool) ((int) ($creds['deposit_enabled'] ?? 0)),
            'deposit_percent' => (int) ($creds['deposit_percent'] ?? 50),
        ];
    }

    private function jwtKey(): string
    {
        return hash('sha256', ($this->jwtSecret !== '' ? $this->jwtSecret : 'mistudio-oauth-state-secret') . '|mp-oauth');
    }
}
