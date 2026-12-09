<?php

declare(strict_types=1);

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;

/**
 * Cliente HTTP oficial de MiStudio hacia la API central de identidad ID · Access & Identity (https://id.leanjr.tech).
 *
 * - Autentica cada llamada servidor-a-servidor con `X-Client-Id` y `X-Client-Secret`.
 * - Nunca expone credenciales de proyecto al frontend.
 * - Soporta verificación remota (`POST /api/v1/auth/verify` con revocación inmediata) y verificación RS256 local vía JWKS.
 * - Soporta aprovisionamiento idempotente (`Idempotency-Key`) para roles `admin` y `staff`, y suspensión con revocación instantánea.
 */
final class IdAuthClient
{
    public const COOKIE_ACCESS  = 'session';
    public const COOKIE_REFRESH = 'session_refresh';
    private const JWKS_TTL_SECONDS = 300;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $serviceKey = '',
        private readonly string $jwksUrl = '',
        private readonly string $jwksCachePath = '',
    ) {
    }

    public function jwksUrl(): string
    {
        if ($this->jwksUrl !== '') {
            return $this->jwksUrl;
        }
        if ($this->baseUrl !== '' && $this->clientId !== '') {
            return rtrim($this->baseUrl, '/') . '/api/v1/jwks/' . rawurlencode($this->clientId);
        }

        return '';
    }

    /**
     * Solo se considera activo cuando URL, Client ID y Client Secret están configurados
     * con valores reales (no placeholders).
     */
    public function isConfigured(): bool
    {
        return $this->baseUrl !== ''
            && $this->clientId !== ''
            && $this->clientSecret !== ''
            && !str_starts_with($this->clientId, '<')
            && !str_starts_with($this->clientSecret, '<');
    }

    public function verifyServiceKey(?string $provided): bool
    {
        if ($this->serviceKey === '' || $provided === null || $provided === '') {
            return false;
        }

        return hash_equals($this->serviceKey, trim($provided));
    }

    // ------------------------------------------------------------------ /api/v1/auth/*

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function login(string $identifier, string $password): array
    {
        return $this->call('/login', 'POST', [
            'identifier' => $identifier,
            'password'   => $password,
        ]);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function verify(string $token): array
    {
        return $this->call('/verify', 'POST', null, $token);
    }

    /**
     * Verifica firma RS256 y expiración de un access token JWT localmente contra el JWKS público de ID.
     * Útil para validación criptográfica sin round-trip (con recarga automática si rotó el `kid`).
     *
     * @return array<string, mixed>|null Payload verificado o null si es inválido/expirado
     */
    public function verifyLocalJwks(string $token): ?array
    {
        $jwks = $this->fetchJwks(false);
        if ($jwks === null) {
            return null;
        }

        try {
            $keys = JWK::parseKeySet($jwks, 'RS256');
            $decoded = JWT::decode($token, $keys);

            return json_decode((string) json_encode($decoded), true) ?: null;
        } catch (\Throwable) {
            // Reintenta una vez refrescando el JWKS por si rotó la clave pública
            $fresh = $this->fetchJwks(true);
            if ($fresh === null) {
                return null;
            }
            try {
                $keys = JWK::parseKeySet($fresh, 'RS256');
                $decoded = JWT::decode($token, $keys);

                return json_decode((string) json_encode($decoded), true) ?: null;
            } catch (\Throwable) {
                return null;
            }
        }
    }

    /** @return array<string, mixed>|null */
    private function fetchJwks(bool $forceRefresh): ?array
    {
        $url = $this->jwksUrl();
        if ($url === '') {
            return null;
        }

        if (!$forceRefresh && $this->jwksCachePath !== '' && is_file($this->jwksCachePath)) {
            $age = time() - (int) @filemtime($this->jwksCachePath);
            if ($age >= 0 && $age < self::JWKS_TTL_SECONDS) {
                $cached = json_decode((string) @file_get_contents($this->jwksCachePath), true);
                if (is_array($cached) && !empty($cached['keys'])) {
                    return $cached;
                }
            }
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $status < 200 || $status >= 300) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['keys'])) {
            return null;
        }

        if ($this->jwksCachePath !== '') {
            $dir = dirname($this->jwksCachePath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents($this->jwksCachePath, $raw);
        }

        return $decoded;
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function me(string $token): array
    {
        return $this->call('/me', 'GET', null, $token);
    }

    /**
     * Renueva sesión en ID con bloqueo single-flight + caché breve (30s) por refreshToken.
     * Evita que peticiones paralelas del panel (agenda/chat/alertas) colisionen al rotar el
     * refresh token cuando caduca el access token de 15 min y cierren la sesión por error.
     *
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public function refresh(string $refreshToken): array
    {
        $key = hash('sha256', $refreshToken);
        $lockDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'mistudio_id_refresh';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0775, true);
        }
        $lockPath = $lockDir . DIRECTORY_SEPARATOR . $key . '.lock';
        $cachePath = $lockDir . DIRECTORY_SEPARATOR . $key . '.json';

        $fp = @fopen($lockPath, 'c+');
        if ($fp !== false) {
            @flock($fp, LOCK_EX);
        }

        try {
            if (is_file($cachePath)) {
                $age = time() - (int) @filemtime($cachePath);
                if ($age >= 0 && $age <= 30) {
                    $cached = json_decode((string) @file_get_contents($cachePath), true);
                    if (is_array($cached) && !empty($cached['ok']) && !empty($cached['data']['token'])) {
                        return $cached;
                    }
                }
            }

            $res = $this->call('/refresh', 'POST', ['refreshToken' => $refreshToken]);

            if (!empty($res['ok']) && !empty($res['data']['token'])) {
                @file_put_contents($cachePath, (string) json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            }

            return $res;
        } finally {
            if ($fp !== false) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
        }
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function logout(?string $refreshToken = null, ?string $token = null): array
    {
        $body = $refreshToken !== null && $refreshToken !== '' ? ['refreshToken' => $refreshToken] : [];

        return $this->call('/logout', 'POST', $body, $token);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function logoutAll(string $token): array
    {
        return $this->call('/logout-all', 'POST', [], $token);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function changePassword(string $token, string $currentPassword, string $newPassword): array
    {
        return $this->call('/change-password', 'POST', [
            'currentPassword' => $currentPassword,
            'newPassword'     => $newPassword,
        ], $token);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function requestEmailChange(
        string $token,
        string $newEmail,
        string $currentPassword,
        string $sendTo = 'new_email',
    ): array {
        return $this->call('/request-email-change', 'POST', [
            'newEmail'        => $newEmail,
            'currentPassword' => $currentPassword,
            'sendTo'          => $sendTo === 'recovery_email' ? 'recovery_email' : 'new_email',
        ], $token);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function confirmEmailChange(string $token, string $code): array
    {
        return $this->call('/confirm-email-change', 'POST', [
            'code' => $code,
        ], $token);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function updateRecoveryEmail(string $token, string $recoveryEmail, string $currentPassword): array
    {
        return $this->call('/recovery-email', 'PATCH', [
            'recoveryEmail'   => $recoveryEmail,
            'currentPassword' => $currentPassword,
        ], $token);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function forgotPassword(string $email, bool $useRecoveryEmail = false): array
    {
        $body = ['email' => $email];
        if ($useRecoveryEmail) {
            $body['useRecoveryEmail'] = true;
        }

        return $this->call('/forgot-password', 'POST', $body);
    }

    /** @return array{ok: bool, status: int, data: array<string, mixed>} */
    public function resetPassword(string $token, string $newPassword): array
    {
        return $this->call('/reset-password', 'POST', [
            'token'       => $token,
            'newPassword' => $newPassword,
        ]);
    }

    // ------------------------------------------------------------------ /api/v1/users/*

    /**
     * Aprovisiona un usuario (`admin` o `staff`) en ID.
     * ID genera la contraseña temporal segura, marca recommendPasswordChange=true y envía el correo oficial.
     *
     * @param array{email: string, name: string, role: string, sendEmail?: bool, loginUrl?: string, passwordChangeMode?: string} $data
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public function provisionUser(array $data, string $idempotencyKey): array
    {
        return $this->call(
            path: '/provision',
            method: 'POST',
            body: $data,
            token: null,
            base: '/api/v1/users',
            extraHeaders: $idempotencyKey !== '' ? ['Idempotency-Key' => $idempotencyKey] : [],
        );
    }

    /**
     * Activa o suspende un usuario en ID. Al suspender (isActive=false), ID revoca todas sus sesiones al instante.
     *
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public function setUserStatus(string $userId, bool $isActive): array
    {
        return $this->call(
            path: '/' . rawurlencode($userId) . '/status',
            method: 'PATCH',
            body: ['isActive' => $isActive],
            token: null,
            base: '/api/v1/users',
        );
    }

    /**
     * Intenta regenerar una contraseña temporal en ID para un usuario existente sin perder sus datos.
     *
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public function resetUserTemporaryPassword(string $userId, string $loginUrl = ''): array
    {
        $body = [
            'sendEmail'          => true,
            'passwordChangeMode' => 'recommended',
        ];
        if ($loginUrl !== '') {
            $body['loginUrl'] = $loginUrl;
        }

        return $this->call(
            path: '/' . rawurlencode($userId) . '/reset-password',
            method: 'POST',
            body: $body,
            token: null,
            base: '/api/v1/users',
        );
    }

    /**
     * Intenta eliminar un usuario en ID (DELETE /api/v1/users/{id}).
     *
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public function deleteUser(string $userId): array
    {
        return $this->call(
            path: '/' . rawurlencode($userId),
            method: 'DELETE',
            body: null,
            token: null,
            base: '/api/v1/users',
        );
    }

    // ------------------------------------------------------------------ HTTP core

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $extraHeaders
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    private function call(
        string $path,
        string $method = 'GET',
        ?array $body = null,
        ?string $token = null,
        string $base = '/api/v1/auth',
        array $extraHeaders = [],
    ): array {
        if (!$this->isConfigured()) {
            return [
                'ok'     => false,
                'status' => 503,
                'data'   => [
                    'error' => 'El servicio central de autenticación ID aún no está configurado en el servidor.',
                    'code'  => 'AUTH_NOT_CONFIGURED',
                ],
            ];
        }

        $url = rtrim($this->baseUrl, '/') . $base . $path;
        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'ok'     => false,
                'status' => 503,
                'data'   => [
                    'error' => 'No se pudo conectar con el servicio de autenticación',
                    'code'  => 'AUTH_UNAVAILABLE',
                ],
            ];
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Client-Id: ' . $this->clientId,
            'X-Client-Secret: ' . $this->clientSecret,
        ];
        if ($token !== null && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        foreach ($extraHeaders as $k => $v) {
            $headers[] = "{$k}: {$v}";
        }

        $opts = [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 12,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $errno !== 0 || $status === 0) {
            return [
                'ok'     => false,
                'status' => 503,
                'data'   => [
                    'error' => 'No se pudo conectar con el servicio de autenticación',
                    'code'  => 'AUTH_UNAVAILABLE',
                ],
            ];
        }

        $decoded = json_decode((string) $raw, true);

        return [
            'ok'     => $status >= 200 && $status < 300,
            'status' => $status,
            'data'   => is_array($decoded) ? $decoded : [],
        ];
    }
}
