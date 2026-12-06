<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;

/**
 * Conector HTTP servidor-a-servidor con la API externa de Login (AUTH_API_URL).
 * Cuando AUTH_API_URL está vacío (desarrollo local), opera en modo autónomo sin bloquear el flujo.
 */
final class ExternalAuthClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $serviceKey,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '';
    }

    public function verifyServiceKey(?string $provided): bool
    {
        if ($this->serviceKey === '' || $provided === null || $provided === '') {
            return false;
        }

        return hash_equals($this->serviceKey, trim($provided));
    }

    /**
     * Registra/valida el titular en la API externa de Login y solicita envío de OTP si está configurada.
     *
     * @param array<string, mixed> $payload
     * @return array{external_user_id: ?string, is_courtesy: bool, otp_sent_externally: bool}
     */
    public function registerOwner(array $payload): array
    {
        if (!$this->isConfigured()) {
            return [
                'external_user_id'    => null,
                'is_courtesy'         => false,
                'otp_sent_externally' => false,
            ];
        }

        $res = $this->post('/api/v1/mistudio/owners/register', $payload);
        if ($res['status'] >= 400) {
            $msg = (string) ($res['body']['message'] ?? $res['body']['error']['message'] ?? 'No se pudo validar tu registro con el servicio de cuentas.');
            throw new AppException($msg, $res['status'] === 409 ? 409 : 422, 'AUTH_API_REJECTED');
        }

        $data = is_array($res['body']['data'] ?? null) ? $res['body']['data'] : $res['body'];

        return [
            'external_user_id'    => isset($data['user_id']) ? (string) $data['user_id'] : (isset($data['id']) ? (string) $data['id'] : null),
            'is_courtesy'         => !empty($data['is_courtesy']),
            'otp_sent_externally' => !empty($data['otp_sent']),
        ];
    }

    /**
     * Verifica OTP en la API externa (cuando está configurada y gestionó el envío).
     */
    public function verifyOwnerOtp(string $email, string $code): bool
    {
        if (!$this->isConfigured()) {
            return true;
        }

        $res = $this->post('/api/v1/mistudio/owners/verify-otp', [
            'email' => $email,
            'code'  => $code,
        ]);

        return $res['status'] >= 200 && $res['status'] < 300;
    }

    /**
     * Notifica a AUTH_API_URL que el pago de suscripción fue aprobado y habilita el acceso del titular.
     */
    public function activateOwnerAccess(string $email, int $tenantId, string $slug, ?string $externalUserId = null): bool
    {
        if (!$this->isConfigured()) {
            return true;
        }

        $res = $this->post('/api/v1/mistudio/owners/activate', [
            'email'               => $email,
            'external_user_id'    => $externalUserId,
            'tenant_id'           => $tenantId,
            'tenant_slug'         => $slug,
            'subscription_status' => 'active',
        ]);

        return $res['status'] >= 200 && $res['status'] < 300;
    }

    /**
     * Sincroniza o autentica cuenta de cliente final contra AUTH_API_URL si está configurada.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function syncClient(string $action, array $payload): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $res = $this->post("/api/v1/mistudio/clients/{$action}", $payload);
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return is_array($res['body']['data'] ?? null) ? $res['body']['data'] : $res['body'];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    private function post(string $path, array $payload): array
    {
        $url = $this->baseUrl . $path;
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 502, 'body' => ['message' => 'Error inicializando conexión con API de Login.']];
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if ($this->serviceKey !== '') {
            $headers[] = 'X-Service-Key: ' . $this->serviceKey;
            $headers[] = 'Authorization: Bearer ' . $this->serviceKey;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return [
            'status' => $status,
            'body'   => is_array($decoded) ? $decoded : [],
        ];
    }
}
