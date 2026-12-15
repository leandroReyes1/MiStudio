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
        $installments = $v->int('installments', min: 1, max: 48) ?? 1;
        $issuerId = $v->string('issuer_id', max: 40);
        $payerEmail = self::safePayerEmail($input['payer_email'] ?? null, (string) ($appt['client_email'] ?? ''), "appt{$appointmentId}");
        $paymentMode = $v->in('payment_mode', ['deposit', 'full']) ?? 'deposit';
        $deviceId = self::safeDeviceId($input['device_id'] ?? null);
        $v->validate();

        $totalPrice = round((float) ($appt['total_price'] ?? 0), 2);
        $deposit = round((float) ($appt['deposit_amount'] ?? 0), 2);
        $isFullPayment = ($paymentMode === 'full') || $deposit <= 0 || $deposit >= $totalPrice;
        $amount = $isFullPayment ? $totalPrice : $deposit;
        $feePct = $this->mp->marketplaceFeePct();
        $fee = $feePct > 0 ? round($amount * ($feePct / 100), 2) : 0.0;

        [$firstName, $lastName] = self::splitFullName((string) ($appt['client_name'] ?? ''));
        $phoneInfo = self::formatMpPhone((string) ($appt['client_phone'] ?? ''));
        $payer = array_filter([
            'email'      => $this->mp->resolvePayerEmail((string) $payerEmail),
            'first_name' => $firstName,
            'last_name'  => $lastName,
        ], static fn (mixed $val): bool => $val !== '');
        if (is_array($input['identification'] ?? null) && !empty($input['identification']['number'])) {
            $payer['identification'] = [
                'type'   => (string) ($input['identification']['type'] ?? 'RFC'),
                'number' => (string) $input['identification']['number'],
            ];
        }

        $serviceName = (string) ($appt['service_name'] ?? 'Servicio');
        $additionalInfo = [
            'items' => [[
                'id'          => 'svc-' . (string) ($appt['service_id'] ?? $appointmentId),
                'title'       => mb_substr($serviceName, 0, 120),
                'description' => mb_substr(($isFullPayment ? 'Pago completo cita ' : 'Anticipo cita ') . $serviceName, 0, 200),
                'category_id' => 'services',
                'quantity'    => 1,
                'unit_price'  => $amount,
            ]],
            'payer' => array_filter([
                'first_name' => $firstName,
                'last_name'  => $lastName,
                'phone'      => $phoneInfo,
            ], static fn (mixed $val): bool => $val !== '' && $val !== null),
        ];
        if (($clientIp = self::detectClientIp()) !== null) {
            $additionalInfo['ip_address'] = $clientIp;
        }

        $payload = [
            'transaction_amount'   => $amount,
            'token'                => $token,
            'description'          => sprintf(
                '%s cita %s · %s',
                $isFullPayment ? 'Pago completo' : 'Anticipo',
                $serviceName,
                $creds['name'],
            ),
            'statement_descriptor' => self::statementDescriptor((string) $creds['name']),
            'installments'         => $installments,
            'payment_method_id'    => $paymentMethodId,
            'external_reference'   => "appt:{$tenantId}:{$appointmentId}",
            'payer'                => $payer,
            'additional_info'      => $additionalInfo,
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

        $extraHeaders = $deviceId !== null && $deviceId !== '' ? ['X-meli-session-id: ' . $deviceId] : [];
        $mpRes = $this->mp->createPayment(
            $payload,
            $creds['access_token'],
            "appt-{$tenantId}-{$appointmentId}-" . substr(sha1((string) $token), 0, 10),
            $extraHeaders,
        );
        $mpId = (string) ($mpRes['id'] ?? '');
        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));
        $mpDetail = isset($mpRes['status_detail']) ? (string) $mpRes['status_detail'] : null;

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
        } elseif ($mpStatus !== 'rejected') {
            $this->appointments->updatePayment($tenantId, $appointmentId, 'pending', $amount, $mpId !== '' ? $mpId : null);
        }

        return [
            'payment_id'     => $mpId,
            'status'         => $mpStatus,
            'status_detail'  => $mpDetail,
            'status_message' => self::humanStatusMessage($mpStatus, $mpDetail),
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
        if ($order['status'] === 'draft_unpaid') {
            $missingProduct = $this->orders->findInsufficientStockProductName($tenantId, $orderId);
            if ($missingProduct !== null) {
                throw new ConflictException(
                    sprintf('Ya no hay suficientes unidades disponibles de "%s". Actualiza tu carrito antes de pagar.', $missingProduct),
                    'INSUFFICIENT_STOCK',
                );
            }
        }

        $creds = $this->requireStudioAccessToken($tenantId);

        $v = new Validator($input);
        $token = $v->string('token', required: true, min: 6, max: 160);
        $paymentMethodId = $v->string('payment_method_id', required: true, min: 2, max: 50);
        $installments = $v->int('installments', min: 1, max: 48) ?? 1;
        $issuerId = $v->string('issuer_id', max: 40);
        $payerEmail = self::safePayerEmail($input['payer_email'] ?? null, (string) ($order['client_email'] ?? ''), "order{$orderId}");
        $deviceId = self::safeDeviceId($input['device_id'] ?? null);
        $v->validate();

        $amount = (float) $order['total_amount'];
        $feePct = $this->mp->marketplaceFeePct();
        $fee = $feePct > 0 ? round($amount * ($feePct / 100), 2) : 0.0;

        [$firstName, $lastName] = self::splitFullName((string) ($order['client_name'] ?? ''));
        $phoneInfo = self::formatMpPhone((string) ($order['client_phone'] ?? ''));
        $payer = array_filter([
            'email'      => $this->mp->resolvePayerEmail((string) $payerEmail),
            'first_name' => $firstName,
            'last_name'  => $lastName,
        ], static fn (mixed $val): bool => $val !== '');
        if ($phoneInfo !== null) {
            $payer['phone'] = $phoneInfo;
        }
        if (is_array($input['identification'] ?? null) && !empty($input['identification']['number'])) {
            $payer['identification'] = [
                'type'   => (string) ($input['identification']['type'] ?? 'RFC'),
                'number' => (string) $input['identification']['number'],
            ];
        }

        $mpItems = $this->buildOrderMpItems($order, $creds['name'], $orderId, $amount);

        $additionalPayer = array_filter([
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'phone'      => $phoneInfo,
        ], static fn (mixed $val): bool => $val !== '' && $val !== null);
        if (!empty($order['created_at'])) {
            try {
                $additionalPayer['registration_date'] = (new DateTimeImmutable((string) $order['created_at']))->format(DATE_ATOM);
            } catch (\Throwable) {
            }
        }

        $additionalInfo = [
            'items' => $mpItems,
            'payer' => $additionalPayer,
        ];
        if (($clientIp = self::detectClientIp()) !== null) {
            $additionalInfo['ip_address'] = $clientIp;
        }
        $addr = is_array($order['delivery_address'] ?? null) ? $order['delivery_address'] : null;
        if ($addr !== null) {
            $additionalInfo['payer']['address'] = array_filter([
                'zip_code'      => (string) ($addr['postal_code'] ?? ''),
                'street_name'   => (string) ($addr['street'] ?? ''),
                'street_number' => (string) ($addr['ext_number'] ?? ''),
            ], static fn (string $val): bool => $val !== '');
            $additionalInfo['shipments'] = [
                'receiver_address' => array_filter([
                    'zip_code'      => (string) ($addr['postal_code'] ?? ''),
                    'street_name'   => (string) ($addr['street'] ?? ''),
                    'street_number' => (string) ($addr['ext_number'] ?? ''),
                    'apartment'     => (string) ($addr['int_number'] ?? ''),
                    'city_name'     => (string) ($addr['city'] ?? ''),
                    'state_name'    => (string) ($addr['state'] ?? ''),
                ], static fn (string $val): bool => $val !== ''),
            ];
        }

        $displayOrderRef = str_starts_with((string) ($order['order_code'] ?? ''), 'DRAFT-')
            ? sprintf('P-%06d', $orderId)
            : (string) $order['order_code'];

        $payload = [
            'transaction_amount'   => $amount,
            'token'                => $token,
            'description'          => sprintf('Pedido %s · %s', $displayOrderRef, $creds['name']),
            'statement_descriptor' => self::statementDescriptor((string) $creds['name']),
            'installments'         => $installments,
            'payment_method_id'    => $paymentMethodId,
            'external_reference'   => "order:{$tenantId}:{$orderId}",
            'binary_mode'          => false,
            'payer'                => $payer,
            'additional_info'      => $additionalInfo,
        ];
        if ($issuerId !== null) {
            $payload['issuer_id'] = $issuerId;
        }
        if ($fee > 0) {
            $payload['application_fee'] = $fee;
        }
        if (($notifUrl = $this->studioWebhookUrl($tenantId)) !== null) {
            $payload['notification_url'] = $notifUrl;
        }

        $extraHeaders = $deviceId !== null && $deviceId !== '' ? ['X-meli-session-id: ' . $deviceId] : [];
        $mpRes = $this->mp->createPayment(
            $payload,
            $creds['access_token'],
            "ord-{$tenantId}-{$orderId}-" . substr(sha1((string) $token), 0, 10),
            $extraHeaders,
        );
        $mpId = (string) ($mpRes['id'] ?? '');
        $mpStatus = strtolower((string) ($mpRes['status'] ?? 'pending'));
        $mpDetail = isset($mpRes['status_detail']) ? (string) $mpRes['status_detail'] : null;

        if (in_array($mpStatus, ['rejected', 'cancelled'], true)) {
            error_log(sprintf(
                '[MercadoPago Order Rejected] tenant=%d order=%d mp_id=%s status=%s detail=%s method=%s amount=%.2f device_id=%s',
                $tenantId,
                $orderId,
                $mpId,
                $mpStatus,
                (string) $mpDetail,
                $paymentMethodId,
                $amount,
                $deviceId !== null ? 'present' : 'missing',
            ));
        }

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

        $finalOrder = null;
        if ($mpStatus === 'approved') {
            $promo = $this->orders->promoteDraftAndMarkPaidOnline($tenantId, $orderId, $mpId);
            $finalOrder = $promo['order'];
            if ($promo['promoted'] && $finalOrder !== null) {
                $this->notifications->notifyOrderCreated($tenantId, $finalOrder);
            }
        } elseif (in_array($mpStatus, ['rejected', 'cancelled'], true)) {
            $this->orders->markDraftRejected($tenantId, $orderId, $mpId !== '' ? $mpId : null);
            $finalOrder = $this->orders->find($tenantId, $orderId);
        } else {
            $finalOrder = $this->orders->find($tenantId, $orderId);
        }

        return [
            'payment_id'     => $mpId,
            'status'         => $mpStatus,
            'status_detail'  => $mpDetail,
            'status_message' => self::humanStatusMessage($mpStatus, $mpDetail),
            'amount'         => $amount,
            'order'          => $finalOrder !== null ? OrderService::enrichOrder($finalOrder) : null,
        ];
    }

    /**
     * Crea una preferencia de Mercado Pago Checkout Pro (/checkout/preferences) con señales antifraude completas
     * para maximizar la tasa de aprobación con tarjetas de débito/crédito, 3DS y saldo en cuenta.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createProductOrderPreference(int $tenantId, int $orderId, array $input = []): array
    {
        $order = $this->orders->find($tenantId, $orderId)
            ?? throw new NotFoundException('El pedido no existe.');

        if ($order['payment_status'] === 'paid') {
            throw new ConflictException('Este pedido ya fue pagado.', 'ALREADY_PAID');
        }
        if ($order['status'] === 'cancelled') {
            throw new ConflictException('No puedes pagar un pedido cancelado.', 'INVALID_STATUS');
        }
        if ($order['status'] === 'draft_unpaid') {
            $missingProduct = $this->orders->findInsufficientStockProductName($tenantId, $orderId);
            if ($missingProduct !== null) {
                throw new ConflictException(
                    sprintf('Ya no hay suficientes unidades disponibles de "%s". Actualiza tu carrito antes de pagar.', $missingProduct),
                    'INSUFFICIENT_STOCK',
                );
            }
        }

        $creds = $this->requireStudioAccessToken($tenantId);
        $tenant = $this->tenants->findById($tenantId);
        $slug = (string) ($tenant['slug'] ?? '');

        $amount = (float) $order['total_amount'];
        $feePct = $this->mp->marketplaceFeePct();
        $fee = $feePct > 0 ? round($amount * ($feePct / 100), 2) : 0.0;

        $payerEmail = self::safePayerEmail($input['payer_email'] ?? null, (string) ($order['client_email'] ?? ''), "order{$orderId}");
        $deviceId = self::safeDeviceId($input['device_id'] ?? null);
        [$firstName, $lastName] = self::splitFullName((string) ($order['client_name'] ?? ''));
        $phoneInfo = self::formatMpPhone((string) ($order['client_phone'] ?? ''));

        $payer = array_filter([
            'email'   => $this->mp->resolvePayerEmail($payerEmail),
            'name'    => $firstName,
            'surname' => $lastName,
        ], static fn (mixed $val): bool => $val !== '');
        if ($phoneInfo !== null) {
            $payer['phone'] = $phoneInfo;
        }
        $addr = is_array($order['delivery_address'] ?? null) ? $order['delivery_address'] : null;
        if ($addr !== null) {
            $payerAddr = array_filter([
                'zip_code'      => (string) ($addr['postal_code'] ?? ''),
                'street_name'   => (string) ($addr['street'] ?? ''),
                'street_number' => (string) ($addr['ext_number'] ?? ''),
            ], static fn (string $val): bool => $val !== '');
            if ($payerAddr !== []) {
                $payer['address'] = $payerAddr;
            }
        }

        $items = $this->buildOrderMpItems($order, $creds['name'], $orderId, $amount, includeCurrency: true);
        $portalBaseUrl = $this->tenantPortalUrl($slug);

        $backUrls = [
            'success' => $portalBaseUrl . '?order_payment=approved&order_id=' . $orderId,
            'failure' => $portalBaseUrl . '?order_payment=rejected&order_id=' . $orderId,
            'pending' => $portalBaseUrl . '?order_payment=pending&order_id=' . $orderId,
        ];

        $payload = [
            'items'                => $items,
            'payer'                => $payer,
            'statement_descriptor' => self::statementDescriptor((string) $creds['name']),
            'external_reference'   => "order:{$tenantId}:{$orderId}",
            'back_urls'            => $backUrls,
            'binary_mode'          => false,
            'metadata'             => [
                'tenant_id' => $tenantId,
                'order_id'  => $orderId,
                'source'    => 'mistudio_store',
            ],
        ];
        if (str_starts_with($portalBaseUrl, 'https://')) {
            $payload['auto_return'] = 'approved';
        }
        if (($notifUrl = $this->studioWebhookUrl($tenantId)) !== null) {
            $payload['notification_url'] = $notifUrl;
        }
        if ($fee > 0) {
            $payload['marketplace_fee'] = $fee;
        }

        $extraHeaders = $deviceId !== null && $deviceId !== '' ? ['X-meli-session-id: ' . $deviceId] : [];
        try {
            $pref = $this->mp->createPreference(
                $payload,
                $creds['access_token'],
                "pref-ord-{$tenantId}-{$orderId}-" . substr(sha1((string) json_encode($items)), 0, 8),
                $extraHeaders,
            );
        } catch (\Throwable $e) {
            error_log(sprintf(
                '[MercadoPago Preference Error] tenant=%d order=%d msg=%s payload=%s',
                $tenantId,
                $orderId,
                $e->getMessage(),
                (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ));
            throw $e;
        }

        $initPoint = (string) ($pref['init_point'] ?? '');
        $sandboxInit = (string) ($pref['sandbox_init_point'] ?? '');
        $useSandbox = str_starts_with($creds['public_key'], 'TEST-') || str_starts_with($creds['access_token'], 'TEST-');
        $checkoutUrl = $useSandbox && $sandboxInit !== '' ? $sandboxInit : ($initPoint !== '' ? $initPoint : $sandboxInit);

        if ($checkoutUrl === '') {
            error_log(sprintf(
                '[MercadoPago Preference Empty URL] tenant=%d order=%d response=%s',
                $tenantId,
                $orderId,
                (string) json_encode($pref, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ));
            throw new AppException('Mercado Pago no devolvió un enlace de pago válido.', 502, 'MP_PREFERENCE_EMPTY');
        }

        return [
            'preference_id'      => (string) ($pref['id'] ?? ''),
            'init_point'         => $initPoint,
            'sandbox_init_point' => $sandboxInit,
            'checkout_url'       => $checkoutUrl,
            'order_id'           => $orderId,
            'order_code'         => (string) ($order['order_code'] ?? ''),
        ];
    }

    /**
     * Consulta el estado de pago de un pedido (incluidos borradores `DRAFT-*`) para polling del modal en el portal.
     *
     * @return array<string, mixed>
     */
    public function getProductOrderPaymentStatus(int $tenantId, int $orderId, int $clientId): array
    {
        $order = $this->orders->find($tenantId, $orderId);
        if ($order === null || (int) ($order['client_id'] ?? 0) !== $clientId) {
            throw new NotFoundException('El pedido no existe.');
        }

        $tx = $this->payments->findLatestByKindAndReference($tenantId, 'product_order', $orderId);
        $mpStatus = strtolower((string) ($tx['status'] ?? ''));
        $mpDetail = null;
        if ($tx !== null && !empty($tx['raw_payload'])) {
            $raw = json_decode((string) $tx['raw_payload'], true);
            if (is_array($raw) && isset($raw['status_detail'])) {
                $mpDetail = (string) $raw['status_detail'];
            }
        }

        $paymentStatus = (string) ($order['payment_status'] ?? 'pending');
        if ($paymentStatus === 'pending' && in_array($mpStatus, ['rejected', 'cancelled'], true) && ($order['status'] ?? '') === 'draft_unpaid') {
            $paymentStatus = 'rejected';
            $order['payment_status'] = 'rejected';
        }

        $enriched = OrderService::enrichOrder($order);

        return [
            'order_id'         => $orderId,
            'code'             => $enriched['code'],
            'status'           => $enriched['status'],
            'payment_status'   => $paymentStatus,
            'mp_status'        => $mpStatus !== '' ? $mpStatus : ($paymentStatus === 'paid' ? 'approved' : $paymentStatus),
            'mp_status_detail' => $mpDetail,
            'status_message'   => $paymentStatus === 'rejected'
                ? ($mpDetail !== null ? self::humanStatusMessage('rejected', $mpDetail) : 'Pago rechazado por el banco o medio de pago.')
                : ($paymentStatus === 'paid' ? '¡Pago aprobado!' : 'Pago en validación.'),
            'order'            => $enriched,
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

        // Checkout Pro envía también topic=merchant_order; responder siempre 200 OK
        if (str_contains($type, 'merchant_order')) {
            return ['received' => true, 'topic' => $type, 'id' => $dataId];
        }

        $resource = [];
        if (str_contains($type, 'preapproval')) {
            $resource = $this->mp->getPreapproval($dataId);
            $status = strtolower((string) ($resource['status'] ?? 'pending'));
            $extRef = (string) ($resource['external_reference'] ?? '');

            return $this->applyPaymentEvent($extRef, $status, null, $dataId, $resource);
        }

        // Para pagos (puede pertenecer a plataforma o a una estética OAuth vía payment_transactions o ?tid=)
        $tx = $this->payments->findByMpPaymentId($dataId);
        $accessToken = null;
        $hintTenantId = null;
        if ($tx !== null && $tx['tenant_id'] !== null && $tx['kind'] !== 'subscription') {
            $hintTenantId = (int) $tx['tenant_id'];
        } else {
            $qTid = filter_var($query['tid'] ?? $query['tenant_id'] ?? null, FILTER_VALIDATE_INT);
            if ($qTid !== false && $qTid > 0) {
                $hintTenantId = (int) $qTid;
            }
        }
        if ($hintTenantId !== null) {
            $creds = $this->tenants->findMpCredentials($hintTenantId);
            if ($creds !== null && !empty($creds['mp_access_token_enc'])) {
                $accessToken = $this->crypto->decrypt((string) $creds['mp_access_token_enc']);
            }
        }

        try {
            $resource = $this->mp->getPayment($dataId, $accessToken);
        } catch (AppException $e) {
            // Si el pago pertenece a otra app temporal (ej. pruebaMiStudio en certificación Checkout Pro),
            // responder siempre HTTP 200 OK para que Mercado Pago valide la recepción del webhook.
            error_log(sprintf('[MercadoPago Webhook 200-OK Fallback] type=%s id=%s msg=%s', $type, $dataId, $e->getMessage()));

            return ['received' => true, 'external_app' => true, 'id' => $dataId];
        }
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
            $existingTx = $this->payments->findByMpPaymentId($mpPaymentId);
            if ($existingTx !== null) {
                $this->payments->updateStatusByMpPaymentId($mpPaymentId, $status, $rawJson);
            } elseif (preg_match('/^order:(\d+):(\d+)$/', $externalRef, $om)) {
                $this->payments->record([
                    'tenant_id'       => (int) $om[1],
                    'kind'            => 'product_order',
                    'reference_id'    => (int) $om[2],
                    'mp_payment_id'   => $mpPaymentId,
                    'payment_method'  => isset($raw['payment_method_id']) ? (string) $raw['payment_method_id'] : null,
                    'amount'          => isset($raw['transaction_amount']) ? (float) $raw['transaction_amount'] : 0.0,
                    'marketplace_fee' => 0.0,
                    'status'          => $status,
                    'raw_payload'     => $rawJson,
                ]);
            }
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

        // Reembolso o contracargo de un pedido de productos (incluye devoluciones manuales desde Mercado Pago)
        if (in_array($status, ['refunded', 'charged_back'], true) && preg_match('/^order:(\d+):(\d+)$/', $externalRef, $m)) {
            $this->orders->markRefunded((int) $m[1], (int) $m[2]);

            return ['received' => true, 'kind' => 'product_order', 'status' => $status, 'refunded' => true];
        }

        // Rechazo de pago sobre un borrador DRAFT-* -> marcar payment_status = 'rejected' sin crear jamás pedido activo
        if (in_array($status, ['rejected', 'cancelled'], true) && preg_match('/^order:(\d+):(\d+)$/', $externalRef, $m)) {
            $this->orders->markDraftRejected((int) $m[1], (int) $m[2], $mpPaymentId);
            error_log(sprintf(
                '[MercadoPago Webhook Order Rejected] tenant=%d order=%d mp_id=%s status=%s detail=%s',
                (int) $m[1],
                (int) $m[2],
                (string) $mpPaymentId,
                $status,
                (string) ($raw['status_detail'] ?? ''),
            ));

            return ['received' => true, 'kind' => 'product_order', 'status' => $status, 'rejected' => true];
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
            $promo = $this->orders->promoteDraftAndMarkPaidOnline((int) $m[1], (int) $m[2], $mpPaymentId);
            if ($promo['promoted'] && $promo['order'] !== null) {
                $this->notifications->notifyOrderCreated((int) $m[1], $promo['order']);
            }

            return ['received' => true, 'kind' => 'product_order', 'activated' => true];
        }

        return ['received' => true, 'status' => $status, 'activated' => false];
    }

    /**
     * Reembolso total y automático de un pedido de productos pagado en línea.
     * Usa el token OAuth del estudio que cobró. Los anticipos/pagos de citas NO se reembolsan (política de no reembolso).
     *
     * @param array<string, mixed> $order
     * @return array{refunded: bool, refund_id: string|null, amount: float}
     */
    public function refundProductOrder(int $tenantId, array $order): array
    {
        $orderId = (int) $order['id'];
        $mpPaymentId = trim((string) ($order['mp_payment_id'] ?? ''));
        $amount = (float) ($order['total_amount'] ?? 0);

        if (($order['payment_status'] ?? '') !== 'paid' || $mpPaymentId === '') {
            return ['refunded' => false, 'refund_id' => null, 'amount' => 0.0];
        }

        $creds = $this->requireStudioAccessToken($tenantId);

        try {
            $res = $this->mp->refundPayment($mpPaymentId, $creds['access_token'], "refund-ord-{$tenantId}-{$orderId}");
        } catch (AppException $e) {
            // Si Mercado Pago indica que ya estaba reembolsado, se considera exitoso
            $current = [];
            try {
                $current = $this->mp->getPayment($mpPaymentId, $creds['access_token']);
            } catch (\Throwable) {
            }
            if (strtolower((string) ($current['status'] ?? '')) !== 'refunded') {
                throw new ConflictException(
                    'No se pudo reembolsar el pago en Mercado Pago: ' . $e->getMessage() . ' El pedido no fue cancelado; intenta de nuevo o haz la devolución desde tu cuenta de Mercado Pago.',
                    'REFUND_FAILED',
                );
            }
            $res = ['id' => null, 'status' => 'approved'];
        }

        $this->payments->record([
            'tenant_id'       => $tenantId,
            'kind'            => 'product_order',
            'reference_id'    => $orderId,
            'mp_payment_id'   => null,
            'payment_method'  => 'refund',
            'amount'          => -1 * $amount,
            'marketplace_fee' => 0,
            'status'          => 'refunded',
            'raw_payload'     => (string) json_encode(['refund' => $res, 'payment_id' => $mpPaymentId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->orders->markRefunded($tenantId, $orderId);

        return [
            'refunded'  => true,
            'refund_id' => isset($res['id']) ? (string) $res['id'] : null,
            'amount'    => $amount,
        ];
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

    /**
     * Construye el listado completo de ítems para Mercado Pago (/v1/payments y /checkout/preferences).
     *
     * @param array<string, mixed> $order
     * @return list<array<string, mixed>>
     */
    private function buildOrderMpItems(array $order, string $studioName, int $orderId, float $amount, bool $includeCurrency = false): array
    {
        $items = [];
        foreach ($order['items'] ?? [] as $it) {
            $prodName = trim((string) ($it['product_name'] ?? '')) ?: 'Producto';
            $row = [
                'id'          => 'prod-' . (string) ($it['product_id'] ?? $it['id'] ?? $orderId),
                'title'       => mb_substr($prodName, 0, 120),
                'description' => mb_substr($prodName . ' · ' . $studioName, 0, 200),
                'category_id' => 'others',
                'quantity'    => max(1, (int) ($it['quantity'] ?? 1)),
                'unit_price'  => round((float) ($it['unit_price'] ?? $amount), 2),
            ];
            if ($includeCurrency) {
                $row['currency_id'] = 'MXN';
            }
            $items[] = $row;
        }
        if ($items === []) {
            $row = [
                'id'          => 'ord-' . $orderId,
                'title'       => 'Pedido ' . sprintf('P-%06d', $orderId),
                'description' => 'Compra de productos en ' . $studioName,
                'category_id' => 'others',
                'quantity'    => 1,
                'unit_price'  => round($amount, 2),
            ];
            if ($includeCurrency) {
                $row['currency_id'] = 'MXN';
            }
            $items[] = $row;
        }

        return $items;
    }

    private function studioWebhookUrl(int $tenantId): ?string
    {
        $base = trim($this->mp->webhookUrl());
        if ($base === '' || !str_starts_with($base, 'https://')) {
            return null;
        }
        $sep = str_contains($base, '?') ? '&' : '?';

        return $base . $sep . 'tid=' . $tenantId;
    }

    private function tenantPortalUrl(string $slug): string
    {
        $cleanSlug = trim($slug);
        if ($this->useSubdomains && $this->baseDomain !== '' && $cleanSlug !== '') {
            return 'https://' . $cleanSlug . '.' . ltrim($this->baseDomain, '.') . '/';
        }
        $base = rtrim($this->appUrl, '/');
        $prefix = $this->basePath !== '' ? '/' . trim($this->basePath, '/') : '';
        if ($cleanSlug !== '') {
            return $base . $prefix . '/s/' . rawurlencode($cleanSlug) . '/';
        }

        return $base . $prefix . '/';
    }

    /** @return array{0: string, 1: string} */
    private static function splitFullName(string $fullName): array
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $fullName));
        if ($clean === '' || in_array(mb_strtolower($clean), ['cliente', 'invitado', 'usuario', 'customer'], true)) {
            return ['', ''];
        }
        $parts = explode(' ', $clean, 2);

        return [trim($parts[0]), trim($parts[1] ?? $parts[0])];
    }

    /** @return array{area_code: string, number: string}|null */
    private static function formatMpPhone(string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '52')) {
            return ['area_code' => '52', 'number' => substr($digits, 2)];
        }
        if (strlen($digits) === 10) {
            return ['area_code' => '52', 'number' => $digits];
        }

        return null;
    }

    private static function safePayerEmail(mixed $raw, string $fallback, string $ref): string
    {
        foreach ([$raw, $fallback] as $candidate) {
            $email = is_scalar($candidate) ? strtolower(trim((string) $candidate)) : '';
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                return $email;
            }
        }

        return "cliente.{$ref}@mistudio.style";
    }

    private static function safeDeviceId(mixed $raw): ?string
    {
        if (!is_scalar($raw)) {
            return null;
        }
        $clean = preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string) $raw) ?? '';

        return $clean !== '' ? substr($clean, 0, 200) : null;
    }

    private static function statementDescriptor(string $studioName): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $studioName);
        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9 ]+/', '', $ascii !== false ? $ascii : $studioName));
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean));

        return $clean !== '' ? substr($clean, 0, 13) : 'MISTUDIO';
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

    private static function humanStatusMessage(string $status, ?string $detail): string
    {
        if ($status === 'approved') {
            return '¡Pago aprobado!';
        }
        if ($status === 'in_process' || $status === 'pending') {
            return 'Tu pago está en validación por Mercado Pago. Te avisaremos en cuanto se acredite.';
        }

        return match ((string) $detail) {
            'cc_rejected_high_risk'                 => 'Mercado Pago rechazó este pago por seguridad. Intenta con otra tarjeta (no uses la misma cuenta del negocio).',
            'cc_rejected_insufficient_amount'       => 'Fondos insuficientes en la tarjeta. Intenta con otra tarjeta.',
            'cc_rejected_bad_filled_security_code'  => 'Código de seguridad (CVV) incorrecto. Verifícalo e intenta de nuevo.',
            'cc_rejected_bad_filled_date'           => 'Fecha de vencimiento incorrecta. Verifícala e intenta de nuevo.',
            'cc_rejected_bad_filled_card_number'    => 'Número de tarjeta incorrecto. Verifícalo e intenta de nuevo.',
            'cc_rejected_bad_filled_other'          => 'Revisa los datos de tu tarjeta e intenta de nuevo.',
            'cc_rejected_call_for_authorize'        => 'Tu banco requiere autorización para este pago. Autorízalo en tu app bancaria o usa otra tarjeta.',
            'cc_rejected_card_disabled'             => 'La tarjeta está desactivada para compras en línea. Actívala en tu app bancaria o usa otra.',
            'cc_rejected_duplicated_payment'        => 'Ya se procesó un pago idéntico hace un momento.',
            'cc_rejected_max_attempts'              => 'Alcanzaste el límite de intentos con esta tarjeta. Prueba con otra.',
            'cc_rejected_blacklist'                 => 'No pudimos procesar esta tarjeta. Intenta con otro medio de pago.',
            default                                 => 'El pago fue rechazado por tu banco o Mercado Pago. Intenta con otra tarjeta.',
        };
    }
}
