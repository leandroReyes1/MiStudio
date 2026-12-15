<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;

/**
 * Cliente HTTP oficial para la API REST de Mercado Pago:
 *  - Suscripciones recurrentes (/preapproval)
 *  - Pagos únicos / SPEI / Anticipos / Pedidos (/v1/payments)
 *  - Marketplace OAuth (/oauth/token y autorización)
 */
final class MercadoPagoClient
{
    private const API_BASE = 'https://api.mercadopago.com';
    private const OAUTH_AUTH_URL = 'https://auth.mercadopago.com.mx/authorization';

    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
        private readonly bool $isProd = true,
    ) {
    }

    public function publicKey(): string
    {
        return (string) ($this->config['public_key'] ?? '');
    }

    public function appId(): string
    {
        return (string) ($this->config['app_id'] ?? '');
    }

    public function integratorId(): string
    {
        return trim((string) ($this->config['integrator_id'] ?? ''));
    }

    public function subscriptionPrice(): float
    {
        return (float) ($this->config['subscription_price'] ?? 299.0);
    }

    public function subscriptionPlanName(): string
    {
        return (string) ($this->config['subscription_plan_name'] ?? 'MiStudio Pro Mensual');
    }

    public function marketplaceFeePct(): float
    {
        return (float) ($this->config['marketplace_fee_pct'] ?? 0.0);
    }

    public function webhookUrl(): string
    {
        return (string) ($this->config['webhook_url'] ?? '');
    }

    public function isSandbox(): bool
    {
        $testPayer = trim((string) ($this->config['test_payer_email'] ?? ''));

        return str_starts_with((string) ($this->config['public_key'] ?? ''), 'TEST-')
            || str_starts_with((string) ($this->config['access_token'] ?? ''), 'TEST-')
            || ($testPayer !== '' && !str_starts_with($testPayer, '<'));
    }

    /** true solo cuando el access token activo es de pruebas (TEST-). */
    public function isTestCredentials(): bool
    {
        return str_starts_with((string) ($this->config['access_token'] ?? ''), 'TEST-');
    }

    private ?string $collectorEmailCache = null;

    /** Correo de la cuenta colectora del MP_ACCESS_TOKEN activo (GET /users/me). Vacío si no se puede consultar. */
    public function collectorEmail(): string
    {
        if ($this->collectorEmailCache !== null) {
            return $this->collectorEmailCache;
        }

        try {
            $me = $this->request('GET', '/users/me', null, $this->platformToken());
            $this->collectorEmailCache = strtolower(trim((string) ($me['email'] ?? '')));
        } catch (\Throwable) {
            $this->collectorEmailCache = '';
        }

        return $this->collectorEmailCache;
    }

    /**
     * Si MP_TEST_PAYER_EMAIL está definido en .env (y no es un placeholder <...>),
     * lo usa como payer.email al enviar peticiones a Mercado Pago sin alterar el correo real guardado en MiStudio.
     */
    public function resolvePayerEmail(string $realEmail): string
    {
        $test = trim((string) ($this->config['test_payer_email'] ?? ''));
        if ($test !== '' && !str_starts_with($test, '<') && filter_var($test, FILTER_VALIDATE_EMAIL) !== false) {
            return strtolower($test);
        }

        return strtolower(trim($realEmail));
    }

    public function buildOAuthUrl(string $state, ?string $redirectUri = null): string
    {
        $appId = $this->appId();
        $redirect = $redirectUri ?: (string) ($this->config['redirect_uri'] ?? '');
        if ($appId === '' || $redirect === '') {
            throw new AppException('Faltan MP_APP_ID o MP_REDIRECT_URI en la configuración.', 500, 'MP_NOT_CONFIGURED');
        }

        return self::OAUTH_AUTH_URL . '?' . http_build_query([
            'client_id'     => $appId,
            'response_type' => 'code',
            'platform_id'   => 'mp',
            'state'         => $state,
            'redirect_uri'  => $redirect,
        ]);
    }

    /** @return array<string, mixed> */
    public function exchangeOAuthCode(string $code, ?string $redirectUri = null): array
    {
        $clientSecret = (string) ($this->config['client_secret'] ?? '');
        if ($clientSecret === '' || str_starts_with($clientSecret, '<')) {
            throw new AppException('Configura MP_CLIENT_SECRET en .env para completar la vinculación OAuth.', 422, 'MP_SECRET_MISSING');
        }

        return $this->request('POST', '/oauth/token', [
            'client_id'     => $this->appId(),
            'client_secret' => $clientSecret,
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => $redirectUri ?: (string) ($this->config['redirect_uri'] ?? ''),
        ], null);
    }

    /** @return array<string, mixed> */
    public function refreshOAuthToken(string $refreshToken): array
    {
        return $this->request('POST', '/oauth/token', [
            'client_id'     => $this->appId(),
            'client_secret' => (string) ($this->config['client_secret'] ?? ''),
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
        ], null);
    }

    /**
     * Crea un plan de suscripción en Mercado Pago (POST /preapproval_plan).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createPreapprovalPlan(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/preapproval_plan', $payload, $this->platformToken(), $idempotencyKey);
    }

    /** Consulta un plan de suscripción (GET /preapproval_plan/{id}). @return array<string, mixed> */
    public function getPreapprovalPlan(string $planId): array
    {
        return $this->request('GET', '/preapproval_plan/' . rawurlencode($planId), null, $this->platformToken());
    }

    /**
     * Actualiza un plan existente en Mercado Pago (PUT /preapproval_plan/{id}).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updatePreapprovalPlan(string $planId, array $payload): array
    {
        return $this->request('PUT', '/preapproval_plan/' . rawurlencode($planId), $payload, $this->platformToken());
    }

    /**
     * Crea una suscripción recurrente con tarjeta (/preapproval).
     *
     * @param array<string, mixed> $payload
     * @param list<string>         $extraHeaders
     * @return array<string, mixed>
     */
    public function createPreapproval(array $payload, ?string $idempotencyKey = null, array $extraHeaders = []): array
    {
        return $this->request('POST', '/preapproval', $payload, $this->platformToken(), $idempotencyKey, $extraHeaders);
    }

    /** @return array<string, mixed> */
    public function getPreapproval(string $id): array
    {
        return $this->request('GET', '/preapproval/' . rawurlencode($id), null, $this->platformToken());
    }

    /** Pausa una suscripción recurrente en Mercado Pago para evitar cobros mientras el estudio está suspendido. @return array<string, mixed> */
    public function pausePreapproval(string $id): array
    {
        return $this->request('PUT', '/preapproval/' . rawurlencode($id), ['status' => 'paused'], $this->platformToken());
    }

    /** Reanuda una suscripción recurrente pausada en Mercado Pago al reactivar el estudio. @return array<string, mixed> */
    public function resumePreapproval(string $id): array
    {
        return $this->request('PUT', '/preapproval/' . rawurlencode($id), ['status' => 'authorized'], $this->platformToken());
    }

    /** Cancela una suscripción recurrente activa en Mercado Pago (PUT /preapproval/{id}). @return array<string, mixed> */
    public function cancelPreapproval(string $id): array
    {
        return $this->request('PUT', '/preapproval/' . rawurlencode($id), ['status' => 'cancelled'], $this->platformToken());
    }

    /**
     * Crea una preferencia de Checkout Pro (/checkout/preferences) con el token OAuth de la estética.
     *
     * @param array<string, mixed> $payload
     * @param list<string>         $extraHeaders
     * @return array<string, mixed>
     */
    public function createPreference(array $payload, ?string $accessToken = null, ?string $idempotencyKey = null, array $extraHeaders = []): array
    {
        return $this->request('POST', '/checkout/preferences', $payload, $accessToken ?: $this->platformToken(), $idempotencyKey, $extraHeaders);
    }

    /**
     * Crea un pago (/v1/payments) — usado para SPEI de suscripción o cobros OAuth de cada estética.
     *
     * @param array<string, mixed> $payload
     * @param list<string>         $extraHeaders
     * @return array<string, mixed>
     */
    public function createPayment(array $payload, ?string $accessToken = null, ?string $idempotencyKey = null, array $extraHeaders = []): array
    {
        return $this->request('POST', '/v1/payments', $payload, $accessToken ?: $this->platformToken(), $idempotencyKey, $extraHeaders);
    }

    /** @return array<string, mixed> */
    public function getPayment(string $paymentId, ?string $accessToken = null): array
    {
        return $this->request('GET', '/v1/payments/' . rawurlencode($paymentId), null, $accessToken ?: $this->platformToken());
    }

    /**
     * Reembolso total de un pago (POST /v1/payments/{id}/refunds) con el token de la cuenta que cobró.
     *
     * @return array<string, mixed>
     */
    public function refundPayment(string $paymentId, ?string $accessToken = null, ?string $idempotencyKey = null): array
    {
        return $this->request(
            'POST',
            '/v1/payments/' . rawurlencode($paymentId) . '/refunds',
            [],
            $accessToken ?: $this->platformToken(),
            $idempotencyKey,
        );
    }

    /** Verifica firma x-signature del webhook de Mercado Pago cuando MP_WEBHOOK_SECRET está configurado. */
    public function verifyWebhookSignature(?string $xSignature, ?string $xRequestId, string $dataId): bool
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        if ($secret === '') {
            if ($this->isProd) {
                error_log('[MercadoPagoClient] MP_WEBHOOK_SECRET vacío en producción; webhook rechazado (fail-closed).');

                return false;
            }

            return true;
        }
        if ($xSignature === null || $xSignature === '') {
            return false;
        }

        $ts = '';
        $v1 = '';
        foreach (explode(',', $xSignature) as $part) {
            [$k, $val] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 'ts') {
                $ts = trim($val);
            } elseif ($k === 'v1') {
                $v1 = trim($val);
            }
        }
        if ($ts === '' || $v1 === '') {
            return false;
        }

        $manifest = sprintf('id:%s;request-id:%s;ts:%s;', strtolower($dataId), (string) $xRequestId, $ts);
        $expected = hash_hmac('sha256', $manifest, $secret);

        return hash_equals($expected, $v1);
    }

    private function platformToken(): string
    {
        $token = (string) ($this->config['access_token'] ?? '');
        if ($token === '') {
            throw new AppException('Falta MP_ACCESS_TOKEN en la configuración.', 500, 'MP_NOT_CONFIGURED');
        }

        return $token;
    }

    /**
     * @param array<string, mixed>|null $payload
     * @param list<string>              $extraHeaders
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload, ?string $token, ?string $idempotencyKey = null, array $extraHeaders = []): array
    {
        $ch = curl_init(self::API_BASE . $path);
        if ($ch === false) {
            throw new AppException('No se pudo inicializar la conexión con Mercado Pago.', 502, 'MP_CONNECTION_ERROR');
        }

        $headers = ['Accept: application/json'];
        if ($token !== null && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers[] = 'X-Idempotency-Key: ' . $idempotencyKey;
        }
        $integratorId = $this->integratorId();
        if ($integratorId !== '') {
            $headers[] = 'x-integrator-id: ' . $integratorId;
        }
        foreach ($extraHeaders as $h) {
            if ($h !== '') {
                $headers[] = $h;
            }
        }

        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
        ];
        if ($payload !== null) {
            // Un arreglo vacío debe viajar como objeto JSON ({}) y no como lista ([])
            $opts[CURLOPT_POSTFIELDS] = $payload === []
                ? '{}'
                : (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new AppException('Error de conexión con Mercado Pago: ' . $curlErr, 502, 'MP_NETWORK_ERROR');
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new AppException('Respuesta inesperada de Mercado Pago.', 502, 'MP_INVALID_RESPONSE');
        }

        if ($status >= 400) {
            $safePayload = $payload;
            if (is_array($safePayload)) {
                if (isset($safePayload['card_token_id'])) {
                    $safePayload['card_token_id'] = '[REDACTED]';
                }
                if (isset($safePayload['token'])) {
                    $safePayload['token'] = '[REDACTED]';
                }
            }
            error_log(sprintf(
                '[MercadoPago API Error] %s %s => HTTP %d | request=%s | response=%s',
                $method,
                $path,
                $status,
                json_encode($safePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (string) $raw,
            ));

            $cause = $decoded['cause'][0]['description'] ?? null;
            $message = (string) ($cause ?: ($decoded['message'] ?? 'Mercado Pago rechazó la operación.'));
            throw new AppException($message, $status >= 500 ? 502 : 422, 'MP_API_ERROR', ['mp_status' => $status, 'mp_response' => $decoded]);
        }

        return $decoded;
    }
}
