<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Repositories\AppointmentRepository;
use App\Repositories\ClientRepository;
use App\Repositories\GlobalUserRepository;
use App\Repositories\TenantRepository;
use App\Support\BookingPolicy;
use App\Support\StudioUrl;
use App\Support\TenantSubscription;
use App\Support\Validator;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Autenticación exclusiva de clientes finales del portal público (*.mistudio.style)
 * mediante redirección OAuth 2.0 centralizada en el dominio raíz (`https://mistudio.style`).
 *
 * Aislamiento arquitectónico estricto:
 *  - NO usa ni toca ID · Access & Identity (https://id.leanjr.tech).
 *  - Usa únicamente `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`
 *    y `CLIENT_JWT_SECRET`.
 *  - Verifica criptográficamente el `id_token` de Google (RS256) contra las llaves públicas
 *    JWKS oficiales de Google con caché local de 1 hora.
 *  - Emite y verifica su propia sesión aislada (cookie `mistudio_client_session`) con
 *    `CLIENT_JWT_SECRET` y rol fijo `role = "client"`.
 */
final class ClientGoogleAuthService
{
    public const COOKIE_NAME = 'mistudio_client_session';

    private const GOOGLE_AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const GOOGLE_TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const GOOGLE_JWKS_URL  = 'https://www.googleapis.com/oauth2/v3/certs';
    private const JWKS_CACHE_TTL   = 3600;
    private const STATE_TTL        = 600; // 10 minutos
    private const HANDOFF_TTL      = 60;  // 60 segundos (un solo uso)
    private const VALID_ISSUERS    = ['https://accounts.google.com', 'accounts.google.com'];

    public function __construct(
        private readonly ClientRepository $clients,
        private readonly GlobalUserRepository $globalUsers,
        private readonly AppointmentRepository $appointments,
        private readonly TenantRepository $tenants,
        private readonly BookingPolicy $policy,
        private readonly string $googleClientId,
        private readonly string $googleClientSecret = '',
        private readonly string $googleRedirectUri = '',
        private readonly string $clientJwtSecret = '',
        private readonly int $sessionTtlDays = 30,
        private readonly string $jwksCachePath = '',
        private readonly string $handoffCacheDir = '',
        private readonly string $appUrl = '',
        private readonly string $basePath = '',
        private readonly string $baseDomain = '',
        private readonly bool $useSubdomains = false,
        private readonly string $fallbackSecret = '',
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->cleanEnv($this->googleClientId) !== '';
    }

    public function isOAuthRedirectConfigured(): bool
    {
        return $this->cleanEnv($this->googleClientId) !== '' && $this->cleanEnv($this->googleClientSecret) !== '';
    }

    public function ttlSeconds(): int
    {
        return max(1, min(90, $this->sessionTtlDays)) * 86400;
    }

    // ------------------------------------------------------------------ Flujo OAuth 2.0 centralizado (mistudio.style)

    /**
     * Paso 1 (`GET /api/client-auth/google/start` en mistudio.style):
     * Valida que el tenant exista y esté activo, firma el `state` con HMAC (10 min)
     * y devuelve la URL oficial de autorización de Google.
     */
    public function buildGoogleAuthorizeUrl(string $tenantSlug, string $returnTo = '/'): string
    {
        if (!$this->isOAuthRedirectConfigured()) {
            throw new AppException(
                'El inicio de sesión con Google aún no está configurado en este servidor.',
                503,
                'GOOGLE_AUTH_UNAVAILABLE',
            );
        }

        $tenant = $this->resolveActiveTenantBySlug($tenantSlug);
        $cleanSlug = strtolower((string) $tenant['slug']);
        $safeReturnTo = $this->sanitizeReturnTo($returnTo);

        $state = $this->signOAuthState([
            'tenant'    => $cleanSlug,
            'return_to' => $safeReturnTo,
            'nonce'     => bin2hex(random_bytes(16)),
            'exp'       => time() + self::STATE_TTL,
        ]);

        $params = [
            'client_id'     => $this->cleanEnv($this->googleClientId),
            'redirect_uri'  => $this->redirectUri(),
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'prompt'        => 'select_account',
        ];

        return self::GOOGLE_AUTH_URL . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Verifica firma HMAC y expiración del parámetro `state` de OAuth.
     *
     * @return array{tenant: string, return_to: string, nonce: string, exp: int}
     */
    public function verifyOAuthState(string $state): array
    {
        $state = trim($state);
        $parts = explode('.', $state, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new ValidationException(['state' => 'Estado de autenticación inválido.']);
        }

        [$payloadB64, $sigB64] = $parts;
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $payloadB64, $this->stateSigningKey(), true));
        if (!hash_equals($expectedSig, $sigB64)) {
            throw new ValidationException(['state' => 'Firma de estado de autenticación inválida.']);
        }

        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        if (!is_array($payload)) {
            throw new ValidationException(['state' => 'Datos de estado inválidos.']);
        }

        $exp = isset($payload['exp']) && is_numeric($payload['exp']) ? (int) $payload['exp'] : 0;
        if ($exp <= time()) {
            throw new ValidationException(['state' => 'Tu intento de inicio de sesión expiró. Vuelve a intentarlo.']);
        }

        $tenant = strtolower(trim((string) ($payload['tenant'] ?? '')));
        if ($tenant === '' || preg_match('/^[a-z0-9][a-z0-9-]*$/', $tenant) !== 1) {
            throw new ValidationException(['state' => 'Estudio inválido en el estado de autenticación.']);
        }

        return [
            'tenant'    => $tenant,
            'return_to' => $this->sanitizeReturnTo((string) ($payload['return_to'] ?? '/')),
            'nonce'     => (string) ($payload['nonce'] ?? ''),
            'exp'       => $exp,
        ];
    }

    /**
     * Paso 2 (`GET /api/client-auth/google/callback` en mistudio.style):
     * Verifica `state`, intercambia `code` en Google Token Endpoint, valida `id_token` (RS256/JWKS),
     * crea/vincula cliente y devuelve la URL de handoff de un solo uso (60 s) hacia el subdominio del estudio.
     *
     * @return array{finish_url: string, tenant: string, return_to: string}
     */
    public function handleGoogleCallback(string $code, string $state): array
    {
        if (!$this->isOAuthRedirectConfigured()) {
            throw new AppException('Google OAuth no está configurado.', 503, 'GOOGLE_AUTH_UNAVAILABLE');
        }

        $stateData = $this->verifyOAuthState($state);
        $tenantSlug = $stateData['tenant'];
        $returnTo = $stateData['return_to'];
        $tenant = $this->resolveActiveTenantBySlug($tenantSlug);
        $tenantId = (int) $tenant['id'];

        $tokenResponse = $this->exchangeCodeForTokens($code);
        $idToken = trim((string) ($tokenResponse['id_token'] ?? ''));
        if ($idToken === '') {
            throw new AppException('Google no devolvió un token de identidad válido.', 502, 'GOOGLE_MISSING_ID_TOKEN');
        }

        // Valida RS256 contra JWKS de Google + upsert en global_users/clients + fusión de invitados + Mis estudios
        $auth = $this->authenticateWithGoogle($tenantId, $idToken);
        $client = $auth['client'];

        $handoffToken = $this->issueHandoffToken(
            tenantId: $tenantId,
            tenantSlug: $tenantSlug,
            clientId: (int) $client['id'],
            globalUserId: (int) ($client['global_user_id'] ?? 0),
            email: (string) ($client['email'] ?? ''),
            needsPhone: (bool) $auth['needs_phone'],
        );

        $finishUrl = $this->buildTenantFinishUrl($tenantSlug, $handoffToken, $returnTo);

        return [
            'finish_url' => $finishUrl,
            'tenant'     => $tenantSlug,
            'return_to'  => $returnTo,
        ];
    }

    /**
     * Paso 3 (`GET /api/client-auth/google/finish` en `{tenant}.mistudio.style`):
     * Valida el `handoff_token` (firma, expiración de 60 s, tenant coincidente y uso único)
     * y emite el JWT definitivo para la cookie `mistudio_client_session`.
     *
     * @return array{token: string, client: array<string, mixed>, needs_phone: bool}
     */
    public function consumeHandoffToken(int $tenantId, string $tenantSlug, string $handoffToken): array
    {
        $handoffToken = trim($handoffToken);
        if ($handoffToken === '') {
            throw new ValidationException(['token' => 'Falta el token de acceso temporal.']);
        }

        try {
            $decoded = (array) JWT::decode($handoffToken, new Key($this->signingKey(), 'HS256'));
        } catch (\Throwable) {
            throw new ValidationException(['token' => 'El enlace de inicio de sesión expiró o no es válido.']);
        }

        if (
            ($decoded['typ'] ?? null) !== 'client_handoff'
            || ($decoded['role'] ?? null) !== 'client'
            || (int) ($decoded['tid'] ?? 0) !== $tenantId
            || strtolower((string) ($decoded['tenant'] ?? '')) !== strtolower(trim($tenantSlug))
        ) {
            throw new ValidationException(['token' => 'El token no corresponde a este estudio.']);
        }

        $jti = trim((string) ($decoded['jti'] ?? ''));
        if ($jti === '' || strlen($jti) > 128) {
            throw new ValidationException(['token' => 'Identificador de token inválido.']);
        }

        // Protección estricta de un solo uso (creación atómica exclusiva)
        $this->markHandoffUsedOrFail($jti);

        $clientId = (int) ($decoded['sub'] ?? 0);
        $globalId = (int) ($decoded['gid'] ?? 0);
        $local = $this->clients->findAuthById($tenantId, $clientId);
        if ($local === null && $globalId > 0) {
            $globalUser = $this->globalUsers->findById($globalId);
            if ($globalUser !== null) {
                $local = $this->ensureLocalClientForGlobalUser($tenantId, $globalUser);
            }
        }

        if ($local === null) {
            throw new AppException('No se pudo encontrar la cuenta del cliente.', 404, 'CLIENT_NOT_FOUND');
        }

        $profile = $this->publicProfile($local);
        $sessionToken = $this->issueSessionToken(
            $tenantId,
            (int) $profile['id'],
            (int) ($profile['global_user_id'] ?? $globalId),
            (string) ($profile['email'] ?? ($decoded['email'] ?? '')),
        );

        return [
            'token'       => $sessionToken,
            'client'      => $profile,
            'needs_phone' => $profile['phone'] === '',
        ];
    }

    /**
     * Construye una URL de redirección segura dentro del estudio actual (para finish o manejo de error).
     *
     * @param array<string, string> $extraQuery
     */
    public function buildTenantReturnUrl(string $tenantSlug, string $returnTo = '/', array $extraQuery = []): string
    {
        $safeReturnTo = $this->sanitizeReturnTo($returnTo);
        $baseUrl = StudioUrl::publicUrl(
            $tenantSlug,
            $this->appUrl !== '' ? $this->appUrl : 'https://mistudio.style',
            $this->basePath,
            $this->baseDomain !== '' ? $this->baseDomain : 'mistudio.style',
            $this->useSubdomains,
        );

        // Separar fragmento (#...) y query string (?...) para anexar parámetros limpiamente
        $hash = '';
        $hashPos = strpos($safeReturnTo, '#');
        if ($hashPos !== false) {
            $hash = substr($safeReturnTo, $hashPos);
            $safeReturnTo = substr($safeReturnTo, 0, $hashPos);
        }

        // Evitar duplicar el prefijo /{slug} en modo path
        if (!$this->useSubdomains) {
            $slugPrefix = rtrim($this->basePath, '/') . '/' . strtolower(trim($tenantSlug));
            if ($safeReturnTo === $slugPrefix || str_starts_with($safeReturnTo, $slugPrefix . '/')) {
                $safeReturnTo = substr($safeReturnTo, strlen($slugPrefix)) ?: '/';
            }
        }

        $pathAndQuery = $safeReturnTo === '/' ? '' : $safeReturnTo;
        if ($extraQuery !== []) {
            $sep = str_contains($pathAndQuery, '?') ? '&' : '?';
            $pathAndQuery .= $sep . http_build_query($extraQuery, '', '&', PHP_QUERY_RFC3986);
        }

        return rtrim($baseUrl, '/') . ($pathAndQuery !== '' ? $pathAndQuery : '/') . $hash;
    }

    /**
     * Sanitiza `return_to` permitiendo únicamente rutas relativas internas del mismo origen.
     */
    public function sanitizeReturnTo(string $returnTo): string
    {
        $clean = trim($returnTo);
        if (
            $clean === ''
            || !str_starts_with($clean, '/')
            || str_starts_with($clean, '//')
            || str_contains($clean, '\\')
            || preg_match('/[\r\n\0]/', $clean) === 1
        ) {
            return '/';
        }

        return substr($clean, 0, 512);
    }

    /**
     * Agrega parámetros de consulta a una ruta relativa `return_to` preservando query y hash.
     *
     * @param array<string, string> $extraQuery
     */
    public function appendQueryToRelativeUrl(string $returnTo, array $extraQuery): string
    {
        $safe = $this->sanitizeReturnTo($returnTo);
        if ($extraQuery === []) {
            return $safe;
        }

        $hash = '';
        $hashPos = strpos($safe, '#');
        if ($hashPos !== false) {
            $hash = substr($safe, $hashPos);
            $safe = substr($safe, 0, $hashPos);
        }

        $sep = str_contains($safe, '?') ? '&' : '?';

        return $safe . $sep . http_build_query($extraQuery, '', '&', PHP_QUERY_RFC3986) . $hash;
    }

    // ------------------------------------------------------------------ Autenticación con ID Token (RS256)

    /**
     * Verifica el ID Token de Google (RS256 + claims), crea/vincula el cliente en BD
     * (fusionando posibles citas previas de invitado con el mismo correo), y emite el
     * JWT de sesión exclusivo del canal de clientes (`mistudio_client_session`).
     *
     * @return array{
     *     client: array<string, mixed>,
     *     token: string,
     *     needs_phone: bool,
     *     retouch_service_ids: list<int>
     * }
     */
    public function authenticateWithGoogle(int $tenantId, string $credential): array
    {
        if (!$this->isConfigured()) {
            throw new AppException(
                'El inicio de sesión con Google aún no está configurado en este servidor.',
                503,
                'GOOGLE_AUTH_UNAVAILABLE',
            );
        }

        $claims = $this->verifyGoogleIdToken($credential);
        $googleSub = $claims['sub'];
        $email = $claims['email'];
        $name = $claims['name'];
        $picture = $claims['picture'];
        $verifiedAt = date('Y-m-d H:i:s');

        // 1) Upsert de identidad global del cliente (cuenta única multi-estudio)
        $globalUser = $this->globalUsers->findByGoogleSub($googleSub)
            ?? $this->globalUsers->findByEmail($email);

        if ($globalUser !== null) {
            $globalId = (int) $globalUser['id'];
            $patch = [
                'google_sub' => $googleSub,
                'google_id'  => $googleSub,
                'email'      => $email,
            ];
            if (empty($globalUser['email_verified_at'])) {
                $patch['email_verified_at'] = $verifiedAt;
            }
            if (trim((string) ($globalUser['name'] ?? '')) === '' && $name !== '') {
                $patch['name'] = $name;
            }
            // Conserva foto personalizada subida por el cliente; solo llena con foto de Google si estaba vacía
            if (empty($globalUser['avatar_url']) && $picture !== '') {
                $patch['avatar_url'] = $picture;
            }
            $this->globalUsers->update($globalId, $patch);
        } else {
            $globalId = $this->globalUsers->create([
                'name'              => $name,
                'phone'             => null,
                'email'             => $email,
                'email_verified_at' => $verifiedAt,
                'avatar_url'        => $picture !== '' ? $picture : null,
                'google_id'         => $googleSub,
                'google_sub'        => $googleSub,
            ]);
        }

        $globalUser = $this->globalUsers->findById($globalId);
        if ($globalUser === null) {
            throw new AppException('No se pudo inicializar la cuenta de cliente.', 500, 'CLIENT_PROVISION_FAILED');
        }

        // 2) Enlazar / crear ficha local en este estudio y fusionar posibles fichas de invitado con el mismo correo
        $local = $this->ensureLocalClientForGoogle($tenantId, $globalUser, $email, $googleSub, $verifiedAt, $picture);
        $clientId = (int) $local['id'];

        $profile = $this->publicProfile($local);
        $token = $this->issueSessionToken($tenantId, $clientId, $globalId, $email);

        return [
            'client'              => $profile,
            'token'               => $token,
            'needs_phone'         => $profile['phone'] === '',
            'retouch_service_ids' => $this->appointments->bookedServiceIdsForClient($tenantId, $clientId),
        ];
    }

    /**
     * Guarda o actualiza el WhatsApp (10 dígitos) del cliente recién autenticado con Google,
     * fusionando automáticamente cualquier historial previo de invitado con ese mismo WhatsApp.
     *
     * @param array<string, mixed> $authenticatedClient
     * @return array{
     *     client: array<string, mixed>,
     *     needs_phone: bool,
     *     retouch_service_ids: list<int>
     * }
     */
    public function savePhone(int $tenantId, array $authenticatedClient, string $rawPhone): array
    {
        $v = new Validator(['phone' => $rawPhone]);
        $phone = (string) $v->phone('phone', required: true, countryCode: $this->policy->countryCode);
        $v->validate();

        $clientId = (int) ($authenticatedClient['id'] ?? 0);
        $local = $this->clients->findAuthById($tenantId, $clientId);
        if ($local === null) {
            throw new AppException('Sesión de cliente no válida.', 401, 'CLIENT_UNAUTHENTICATED');
        }

        $globalId = (int) ($local['global_user_id'] ?? 0);

        // Verificar que otro usuario global no tenga ya ese número registrado
        $existingGlobal = $this->globalUsers->findByPhone($phone);
        if ($existingGlobal !== null && (int) $existingGlobal['id'] !== $globalId) {
            throw new ConflictException(
                'Ese número de WhatsApp ya pertenece a otra cuenta. Inicia sesión con esa cuenta o usa otro número.',
                'PHONE_TAKEN',
            );
        }

        // Si existe una ficha local de invitado en este estudio con ese teléfono, fusionarla sin duplicar
        $existingLocalByPhone = $this->clients->findAuthByPhone($tenantId, $phone);
        if ($existingLocalByPhone !== null && (int) $existingLocalByPhone['id'] !== $clientId) {
            $otherGid = (int) ($existingLocalByPhone['global_user_id'] ?? 0);
            if ($otherGid > 0 && $otherGid !== $globalId) {
                throw new ConflictException(
                    'Ese número de WhatsApp ya está vinculado a otra cuenta en este negocio.',
                    'PHONE_TAKEN',
                );
            }
            $this->clients->mergeGuestClientInto($tenantId, (int) $existingLocalByPhone['id'], $clientId);
        }

        if ($globalId > 0) {
            $this->globalUsers->update($globalId, ['phone' => $phone]);
        }
        $this->clients->linkAccount($tenantId, $clientId, ['phone' => $phone]);

        $updated = $this->clients->findAuthById($tenantId, $clientId) ?? $local;
        $profile = $this->publicProfile($updated);

        return [
            'client'              => $profile,
            'needs_phone'         => $profile['phone'] === '',
            'retouch_service_ids' => $this->appointments->bookedServiceIdsForClient($tenantId, $clientId),
        ];
    }

    /**
     * Verifica firma, expiración y rol estricto (`role === 'client'`) del token `mistudio_client_session`.
     *
     * @return array<string, mixed>|null
     */
    public function verifySessionToken(?string $token): ?array
    {
        if ($token === null || trim($token) === '') {
            return null;
        }

        try {
            $decoded = (array) JWT::decode(trim($token), new Key($this->signingKey(), 'HS256'));
        } catch (\Throwable) {
            return null;
        }

        if (($decoded['role'] ?? null) !== 'client' || ($decoded['typ'] ?? null) !== 'client') {
            return null;
        }

        $sub = (int) ($decoded['sub'] ?? 0);
        $gid = (int) ($decoded['gid'] ?? 0);
        if ($sub <= 0 && $gid <= 0) {
            return null;
        }

        return $decoded;
    }

    /**
     * Resuelve el perfil del cliente en `$tenantId` desde la cookie `mistudio_client_session`.
     * Si el cliente visita otro estudio de MiStudio con la misma cookie multi-subdominio,
     * auto-vincula su ficha local en ese estudio manteniendo sus datos aislados por tenant.
     *
     * @return array<string, mixed>|null
     */
    public function resolveClientFromToken(int $tenantId, ?string $token): ?array
    {
        $claims = $this->verifySessionToken($token);
        if ($claims === null) {
            return null;
        }

        $gid = (int) ($claims['gid'] ?? 0);
        if ($gid > 0) {
            $globalUser = $this->globalUsers->findById($gid);
            if ($globalUser === null) {
                return null;
            }
            $local = $this->ensureLocalClientForGlobalUser($tenantId, $globalUser);

            return $this->publicProfile($local);
        }

        if ((int) ($claims['tid'] ?? 0) !== $tenantId) {
            return null;
        }

        $row = $this->clients->findAuthById($tenantId, (int) ($claims['sub'] ?? 0));

        return $row === null ? null : $this->publicProfile($row);
    }

    /** @return list<int> */
    public function retouchServiceIds(int $tenantId, int $clientId): array
    {
        return $this->appointments->bookedServiceIdsForClient($tenantId, $clientId);
    }

    /**
     * Verificación criptográfica completa (RS256) del ID Token de Google contra JWKS oficial.
     *
     * @return array{sub: string, email: string, name: string, picture: string}
     */
    public function verifyGoogleIdToken(string $credential): array
    {
        $credential = trim($credential);
        $parts = explode('.', $credential);
        if (count($parts) !== 3) {
            throw new ValidationException(['credential' => 'Token de Google inválido.']);
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $header = json_decode($this->base64UrlDecode($headerB64), true);
        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        $signature = $this->base64UrlDecode($sigB64);

        if (!is_array($header) || !is_array($payload) || $signature === '') {
            throw new ValidationException(['credential' => 'No se pudo leer el token de Google.']);
        }

        if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid']) || !is_string($header['kid'])) {
            throw new ValidationException(['credential' => 'Algoritmo o llave del token de Google no soportados.']);
        }

        $jwk = $this->findGoogleJwk($header['kid']);
        if ($jwk === null) {
            throw new ValidationException(['credential' => 'No se pudo validar la firma pública de Google. Intenta de nuevo.']);
        }

        $pem = $this->rsaJwkToPem($jwk);
        if ($pem === null) {
            throw new ValidationException(['credential' => 'Llave pública de Google inválida.']);
        }

        $signingInput = $headerB64 . '.' . $payloadB64;
        $verified = openssl_verify($signingInput, $signature, $pem, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            throw new ValidationException(['credential' => 'Firma del token de Google inválida.']);
        }

        // Validación estricta de claims estándar OIDC
        $now = time();
        $aud = (string) ($payload['aud'] ?? '');
        if ($aud === '' || !hash_equals($this->cleanEnv($this->googleClientId), $aud)) {
            throw new ValidationException(['credential' => 'El token de Google no corresponde a esta aplicación.']);
        }

        $iss = (string) ($payload['iss'] ?? '');
        if (!in_array($iss, self::VALID_ISSUERS, true)) {
            throw new ValidationException(['credential' => 'Emisor del token de Google no reconocido.']);
        }

        $exp = isset($payload['exp']) && is_numeric($payload['exp']) ? (int) $payload['exp'] : 0;
        if ($exp <= $now - 60) {
            throw new ValidationException(['credential' => 'El token de Google expiró. Intenta iniciar sesión nuevamente.']);
        }

        if (isset($payload['iat']) && is_numeric($payload['iat']) && (int) $payload['iat'] > $now + 60) {
            throw new ValidationException(['credential' => 'La marca de tiempo del token de Google no es válida.']);
        }

        $emailVerified = $payload['email_verified'] ?? false;
        $isEmailVerified = $emailVerified === true || $emailVerified === 'true' || $emailVerified === 1;
        $sub = trim((string) ($payload['sub'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));

        if (!$isEmailVerified || $sub === '' || strlen($sub) > 64 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException(['credential' => 'Tu cuenta de Google debe tener un correo verificado.']);
        }

        $rawName = trim((string) ($payload['name'] ?? ''));
        if ($rawName === '') {
            $rawName = trim(((string) ($payload['given_name'] ?? '')) . ' ' . ((string) ($payload['family_name'] ?? '')));
        }
        if ($rawName === '') {
            $rawName = strstr($email, '@', true) ?: 'Cliente MiStudio';
        }

        $picture = trim((string) ($payload['picture'] ?? ''));
        if ($picture !== '' && !str_starts_with($picture, 'https://')) {
            $picture = '';
        }

        return [
            'sub'     => $sub,
            'email'   => $email,
            'name'    => mb_substr($rawName, 0, 150),
            'picture' => $picture,
        ];
    }

    // ------------------------------------------------------------------ Helpers internos OAuth / Tenant / Handoff

    /** @return array<string, mixed> */
    private function resolveActiveTenantBySlug(string $tenantSlug): array
    {
        $cleanSlug = strtolower(trim($tenantSlug));
        if ($cleanSlug === '' || preg_match('/^[a-z0-9][a-z0-9-]*$/', $cleanSlug) !== 1) {
            throw new ValidationException(['tenant' => 'El identificador del estudio no es válido.']);
        }

        $tenant = $this->tenants->findBySlug($cleanSlug);
        if ($tenant === null) {
            throw new AppException('El estudio solicitado no existe.', 404, 'TENANT_NOT_FOUND');
        }

        $sub = TenantSubscription::evaluate($tenant);
        if (!$sub['allowed']) {
            throw new AppException('Este estudio no se encuentra activo temporalmente.', 403, 'STUDIO_INACTIVE');
        }

        return $tenant;
    }

    private function redirectUri(): string
    {
        $configured = $this->cleanEnv($this->googleRedirectUri);
        if ($configured !== '') {
            return $configured;
        }

        $root = rtrim($this->appUrl !== '' ? $this->appUrl : 'https://mistudio.style', '/');
        $prefix = rtrim($this->basePath, '/');

        return $root . $prefix . '/api/client-auth/google/callback';
    }

    private function buildTenantFinishUrl(string $tenantSlug, string $handoffToken, string $returnTo): string
    {
        $cleanSlug = strtolower(trim($tenantSlug));
        $query = http_build_query([
            'token'     => $handoffToken,
            'return_to' => $returnTo,
        ], '', '&', PHP_QUERY_RFC3986);

        if ($this->useSubdomains) {
            $base = StudioUrl::publicUrl(
                $cleanSlug,
                $this->appUrl !== '' ? $this->appUrl : 'https://mistudio.style',
                $this->basePath,
                $this->baseDomain !== '' ? $this->baseDomain : 'mistudio.style',
                true,
            );

            return rtrim($base, '/') . '/api/client-auth/google/finish?' . $query;
        }

        $root = rtrim($this->appUrl !== '' ? $this->appUrl : 'https://mistudio.style', '/');
        $prefix = rtrim($this->basePath, '/');

        return $root . $prefix . '/api/client-auth/google/finish?tenant=' . rawurlencode($cleanSlug) . '&' . $query;
    }

    /** @return array<string, mixed> */
    private function exchangeCodeForTokens(string $code): array
    {
        $code = trim($code);
        if ($code === '') {
            throw new ValidationException(['code' => 'Falta el código de autorización de Google.']);
        }

        $postFields = http_build_query([
            'code'          => $code,
            'client_id'     => $this->cleanEnv($this->googleClientId),
            'client_secret' => $this->cleanEnv($this->googleClientSecret),
            'redirect_uri'  => $this->redirectUri(),
            'grant_type'    => 'authorization_code',
        ], '', '&', PHP_QUERY_RFC3986);

        $raw = $this->httpPostForm(self::GOOGLE_TOKEN_URL, $postFields);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !empty($data['error']) || empty($data['id_token'])) {
            $errCode = is_array($data) ? (string) ($data['error'] ?? 'no_id_token') : 'empty_or_invalid_response';
            $errDesc = is_array($data) ? (string) ($data['error_description'] ?? '') : '';
            error_log(sprintf(
                '[ClientGoogleAuth] Token exchange failed: error=%s desc=%s redirect_uri=%s',
                $errCode,
                $errDesc,
                $this->redirectUri(),
            ));
            throw new AppException(
                'No se pudo intercambiar el código de autorización con Google.',
                502,
                'GOOGLE_TOKEN_EXCHANGE_FAILED',
            );
        }

        return $data;
    }

    /** @param array<string, mixed> $payload */
    private function signOAuthState(array $payload): string
    {
        $payloadB64 = $this->base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $sigB64 = $this->base64UrlEncode(hash_hmac('sha256', $payloadB64, $this->stateSigningKey(), true));

        return $payloadB64 . '.' . $sigB64;
    }

    private function issueHandoffToken(
        int $tenantId,
        string $tenantSlug,
        int $clientId,
        int $globalUserId,
        string $email,
        bool $needsPhone,
    ): string {
        $now = time();

        return JWT::encode([
            'typ'         => 'client_handoff',
            'role'        => 'client',
            'jti'         => bin2hex(random_bytes(16)),
            'sub'         => $clientId,
            'gid'         => $globalUserId,
            'tid'         => $tenantId,
            'tenant'      => strtolower(trim($tenantSlug)),
            'email'       => $email,
            'needs_phone' => $needsPhone,
            'iat'         => $now,
            'exp'         => $now + self::HANDOFF_TTL,
        ], $this->signingKey(), 'HS256');
    }

    private function markHandoffUsedOrFail(string $jti): void
    {
        $dir = $this->handoffCacheDir !== ''
            ? $this->handoffCacheDir
            : (dirname(__DIR__, 2) . '/var/cache/client_oauth_used');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'mistudio_client_oauth_used';
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }

        $hash = hash('sha256', $jti);
        $file = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $hash . '.used';

        $fp = @fopen($file, 'xb');
        if ($fp === false) {
            if (is_file($file)) {
                throw new ValidationException(['token' => 'Este enlace de inicio de sesión ya fue utilizado.']);
            }
            error_log('[ClientGoogleAuth] Cannot write handoff lock file in ' . $dir);
            throw new AppException('Error temporal de almacenamiento de sesión.', 500, 'HANDOFF_STORAGE_ERROR');
        }
        fwrite($fp, (string) time());
        fclose($fp);

        // Limpieza ligera de marcadores viejos (> 5 min) para no acumular archivos
        $files = @glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '*.used');
        if (is_array($files) && count($files) > 50) {
            $cutoff = time() - 300;
            foreach ($files as $f) {
                $mtime = @filemtime($f);
                if ($mtime !== false && $mtime < $cutoff) {
                    @unlink($f);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $globalUser
     * @return array<string, mixed>
     */
    private function ensureLocalClientForGoogle(
        int $tenantId,
        array $globalUser,
        string $email,
        string $googleSub,
        string $verifiedAt,
        string $picture,
    ): array {
        $globalId = (int) $globalUser['id'];
        $local = $this->clients->findAuthByGlobalUser($tenantId, $globalId)
            ?? $this->clients->findAuthByGoogleSub($tenantId, $googleSub);

        // Buscar también fichas locales existentes con el mismo correo (invitados previos o cuentas antiguas)
        $matchingEmailRows = $this->clients->findAllAuthByEmail($tenantId, $email);
        if ($local === null) {
            foreach ($matchingEmailRows as $candidate) {
                $candGid = (int) ($candidate['global_user_id'] ?? 0);
                if ($candGid === 0 || $candGid === $globalId) {
                    $local = $candidate;
                    break;
                }
            }
            // Si aún existe una fila con el mismo correo verificado (evita 1062 uq_clients_tenant_email), reutilizarla
            if ($local === null && $matchingEmailRows !== []) {
                $local = $matchingEmailRows[0];
            }
        }

        if ($local === null && !empty($globalUser['phone'])) {
            $byPhone = $this->clients->findAuthByPhone($tenantId, (string) $globalUser['phone']);
            if ($byPhone !== null && (empty($byPhone['global_user_id']) || (int) $byPhone['global_user_id'] === $globalId)) {
                $local = $byPhone;
            }
        }

        if ($local !== null) {
            $clientId = (int) $local['id'];
            $patch = [
                'global_user_id' => $globalId,
                'email'          => $email,
                'google_sub'     => $googleSub,
                'google_id'      => $googleSub,
            ];
            if (empty($local['email_verified_at'])) {
                $patch['email_verified_at'] = $verifiedAt;
            }
            if (trim((string) ($local['name'] ?? '')) === '' && !empty($globalUser['name'])) {
                $patch['name'] = (string) $globalUser['name'];
            }
            if (empty($local['phone']) && !empty($globalUser['phone'])) {
                $candidatePhone = (string) $globalUser['phone'];
                $otherByPhone = $this->clients->findAuthByPhone($tenantId, $candidatePhone);
                if ($otherByPhone === null || (int) $otherByPhone['id'] === $clientId) {
                    $patch['phone'] = $candidatePhone;
                } elseif (empty($otherByPhone['global_user_id']) || (int) $otherByPhone['global_user_id'] === $globalId) {
                    $this->clients->mergeGuestClientInto($tenantId, (int) $otherByPhone['id'], $clientId);
                    $patch['phone'] = $candidatePhone;
                }
            }
            if (empty($local['avatar_url'])) {
                $avatar = !empty($globalUser['avatar_url']) ? (string) $globalUser['avatar_url'] : $picture;
                if ($avatar !== '') {
                    $patch['avatar_url'] = $avatar;
                }
            }
            $this->clients->linkAccount($tenantId, $clientId, $patch);
        } else {
            $createPhone = !empty($globalUser['phone']) ? (string) $globalUser['phone'] : null;
            if ($createPhone !== null) {
                $otherByPhone = $this->clients->findAuthByPhone($tenantId, $createPhone);
                if ($otherByPhone !== null) {
                    $createPhone = null;
                }
            }
            $clientId = $this->clients->createAccount($tenantId, [
                'global_user_id'    => $globalId,
                'name'              => (string) $globalUser['name'],
                'phone'             => $createPhone,
                'email'             => $email,
                'email_verified_at' => $verifiedAt,
                'avatar_url'        => !empty($globalUser['avatar_url']) ? (string) $globalUser['avatar_url'] : ($picture !== '' ? $picture : null),
                'password_hash'     => $globalUser['password_hash'] ?? null,
                'google_id'         => $googleSub,
                'google_sub'        => $googleSub,
            ]);
        }

        // Fusionar automáticamente cualquier ficha extra de invitado con el mismo correo verificado
        $inheritedPhone = null;
        foreach ($matchingEmailRows as $guest) {
            $guestId = (int) $guest['id'];
            if ($guestId === $clientId) {
                continue;
            }
            $guestGid = (int) ($guest['global_user_id'] ?? 0);
            if ($guestGid !== 0 && $guestGid !== $globalId) {
                continue;
            }
            if ($inheritedPhone === null && !empty($guest['phone'])) {
                $inheritedPhone = (string) $guest['phone'];
            }
            $this->clients->mergeGuestClientInto($tenantId, $guestId, $clientId);
        }

        $fresh = $this->clients->findAuthById($tenantId, $clientId);
        if ($fresh !== null && empty($fresh['phone'])) {
            $candidatePhone = $inheritedPhone ?? (!empty($globalUser['phone']) ? (string) $globalUser['phone'] : null);
            if ($candidatePhone !== null && $candidatePhone !== '') {
                $otherGlobal = $this->globalUsers->findByPhone($candidatePhone);
                if ($otherGlobal === null || (int) $otherGlobal['id'] === $globalId) {
                    $this->globalUsers->update($globalId, ['phone' => $candidatePhone]);
                    $this->clients->linkAccount($tenantId, $clientId, ['phone' => $candidatePhone]);
                    $fresh = $this->clients->findAuthById($tenantId, $clientId);
                }
            }
        } elseif ($fresh !== null && !empty($fresh['phone']) && empty($globalUser['phone'])) {
            $existingPhone = (string) $fresh['phone'];
            $otherGlobal = $this->globalUsers->findByPhone($existingPhone);
            if ($otherGlobal === null || (int) $otherGlobal['id'] === $globalId) {
                $this->globalUsers->update($globalId, ['phone' => $existingPhone]);
            }
        }

        return $fresh ?? [
            'id'             => $clientId,
            'global_user_id' => $globalId,
            'name'           => (string) $globalUser['name'],
            'phone'          => $globalUser['phone'] ?? null,
            'email'          => $email,
            'avatar_url'     => $globalUser['avatar_url'] ?? ($picture !== '' ? $picture : null),
            'password_hash'  => $globalUser['password_hash'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $globalUser
     * @return array<string, mixed>
     */
    private function ensureLocalClientForGlobalUser(int $tenantId, array $globalUser): array
    {
        $gid = (int) $globalUser['id'];
        $local = $this->clients->findAuthByGlobalUser($tenantId, $gid);
        if ($local !== null) {
            $patch = [];
            if (empty($local['avatar_url']) && !empty($globalUser['avatar_url'])) {
                $patch['avatar_url'] = (string) $globalUser['avatar_url'];
            }
            if (empty($local['phone']) && !empty($globalUser['phone'])) {
                $byPhone = $this->clients->findAuthByPhone($tenantId, (string) $globalUser['phone']);
                if ($byPhone === null) {
                    $patch['phone'] = (string) $globalUser['phone'];
                }
            }
            if ($patch !== []) {
                $this->clients->linkAccount($tenantId, (int) $local['id'], $patch);
                $local = $this->clients->findAuthById($tenantId, (int) $local['id']) ?? $local;
            }

            return $local;
        }

        if (!empty($globalUser['phone'])) {
            $byPhone = $this->clients->findAuthByPhone($tenantId, (string) $globalUser['phone']);
            if ($byPhone !== null && (empty($byPhone['global_user_id']) || (int) $byPhone['global_user_id'] === $gid)) {
                $cid = (int) $byPhone['id'];
                $this->clients->linkAccount($tenantId, $cid, [
                    'global_user_id'    => $gid,
                    'name'              => $globalUser['name'],
                    'email'             => $globalUser['email'],
                    'email_verified_at' => $globalUser['email_verified_at'] ?? null,
                    'avatar_url'        => !empty($byPhone['avatar_url']) ? $byPhone['avatar_url'] : ($globalUser['avatar_url'] ?? null),
                    'password_hash'     => $globalUser['password_hash'] ?? null,
                    'google_id'         => $globalUser['google_id'] ?? ($globalUser['google_sub'] ?? null),
                    'google_sub'        => $globalUser['google_sub'] ?? ($globalUser['google_id'] ?? null),
                ]);

                return $this->clients->findAuthById($tenantId, $cid) ?? $byPhone;
            }
        }

        if (!empty($globalUser['email'])) {
            $byEmail = $this->clients->findAuthByEmail($tenantId, (string) $globalUser['email']);
            if ($byEmail !== null && (empty($byEmail['global_user_id']) || (int) $byEmail['global_user_id'] === $gid)) {
                $cid = (int) $byEmail['id'];
                $this->clients->linkAccount($tenantId, $cid, [
                    'global_user_id'    => $gid,
                    'name'              => $globalUser['name'],
                    'phone'             => !empty($globalUser['phone']) ? $globalUser['phone'] : ($byEmail['phone'] ?? null),
                    'email_verified_at' => $globalUser['email_verified_at'] ?? null,
                    'avatar_url'        => !empty($byEmail['avatar_url']) ? $byEmail['avatar_url'] : ($globalUser['avatar_url'] ?? null),
                    'password_hash'     => $globalUser['password_hash'] ?? null,
                    'google_id'         => $globalUser['google_id'] ?? ($globalUser['google_sub'] ?? null),
                    'google_sub'        => $globalUser['google_sub'] ?? ($globalUser['google_id'] ?? null),
                ]);

                return $this->clients->findAuthById($tenantId, $cid) ?? $byEmail;
            }
        }

        $cid = $this->clients->createAccount($tenantId, [
            'global_user_id'    => $gid,
            'name'              => (string) $globalUser['name'],
            'phone'             => !empty($globalUser['phone']) ? (string) $globalUser['phone'] : null,
            'email'             => $globalUser['email'] ?? null,
            'email_verified_at' => $globalUser['email_verified_at'] ?? null,
            'avatar_url'        => $globalUser['avatar_url'] ?? null,
            'password_hash'     => $globalUser['password_hash'] ?? null,
            'google_id'         => $globalUser['google_id'] ?? ($globalUser['google_sub'] ?? null),
            'google_sub'        => $globalUser['google_sub'] ?? ($globalUser['google_id'] ?? null),
        ]);

        return $this->clients->findAuthById($tenantId, $cid) ?? [
            'id'             => $cid,
            'global_user_id' => $gid,
            'name'           => (string) $globalUser['name'],
            'phone'          => $globalUser['phone'] ?? null,
            'email'          => $globalUser['email'] ?? null,
            'avatar_url'     => $globalUser['avatar_url'] ?? null,
            'password_hash'  => $globalUser['password_hash'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>
     */
    private function publicProfile(?array $row): array
    {
        $phone = trim((string) ($row['phone'] ?? ''));

        return [
            'id'             => (int) ($row['id'] ?? 0),
            'global_user_id' => isset($row['global_user_id']) ? (int) $row['global_user_id'] : null,
            'name'           => (string) ($row['name'] ?? ''),
            'phone'          => $phone,
            'email'          => $row['email'] ?? null,
            'avatar_url'     => $row['avatar_url'] ?? null,
            'has_password'   => !empty($row['password_hash']),
            'google_linked'  => !empty($row['google_sub']) || !empty($row['google_id']),
            'needs_phone'    => $phone === '',
        ];
    }

    private function issueSessionToken(int $tenantId, int $clientId, int $globalUserId, string $email): string
    {
        $now = time();

        return JWT::encode([
            'sub'   => $clientId,
            'gid'   => $globalUserId,
            'tid'   => $tenantId,
            'role'  => 'client',
            'typ'   => 'client',
            'email' => $email,
            'iat'   => $now,
            'exp'   => $now + $this->ttlSeconds(),
        ], $this->signingKey(), 'HS256');
    }

    private function signingKey(): string
    {
        $raw = trim($this->clientJwtSecret);
        if ($raw === '') {
            $raw = trim($this->fallbackSecret) !== '' ? trim($this->fallbackSecret) : 'mistudio-client-local-dev-secret';
        }

        return hash('sha256', 'mistudio-client-session-v1:' . $raw);
    }

    private function stateSigningKey(): string
    {
        $raw = trim($this->clientJwtSecret);
        if ($raw === '') {
            $raw = trim($this->fallbackSecret) !== '' ? trim($this->fallbackSecret) : 'mistudio-client-local-dev-secret';
        }

        return hash('sha256', 'mistudio-client-oauth-state-v1:' . $raw);
    }

    /**
     * Obtiene la llave pública JWK de Google para el `kid` dado, usando caché local de 1 hora
     * y refresco automático si Google rotó sus llaves.
     *
     * @return array<string, mixed>|null
     */
    private function findGoogleJwk(string $kid): ?array
    {
        $keys = $this->loadGoogleJwks(forceRefresh: false);
        foreach ($keys as $k) {
            if (is_array($k) && ($k['kid'] ?? null) === $kid && ($k['kty'] ?? null) === 'RSA') {
                return $k;
            }
        }

        $keys = $this->loadGoogleJwks(forceRefresh: true);
        foreach ($keys as $k) {
            if (is_array($k) && ($k['kid'] ?? null) === $kid && ($k['kty'] ?? null) === 'RSA') {
                return $k;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function loadGoogleJwks(bool $forceRefresh): array
    {
        $cachePath = $this->jwksCachePath !== ''
            ? $this->jwksCachePath
            : (dirname(__DIR__, 2) . '/var/cache/google_jwks.json');

        if (!$forceRefresh && is_file($cachePath)) {
            $mtime = @filemtime($cachePath);
            if ($mtime !== false && (time() - $mtime) < self::JWKS_CACHE_TTL) {
                $cached = json_decode((string) @file_get_contents($cachePath), true);
                if (is_array($cached['keys'] ?? null)) {
                    return $cached['keys'];
                }
            }
        }

        $raw = $this->httpGet(self::GOOGLE_JWKS_URL);
        if ($raw === null) {
            if (is_file($cachePath)) {
                $cached = json_decode((string) @file_get_contents($cachePath), true);
                if (is_array($cached['keys'] ?? null)) {
                    return $cached['keys'];
                }
            }

            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded['keys'] ?? null)) {
            return [];
        }

        $dir = dirname($cachePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            @file_put_contents($cachePath, $raw, LOCK_EX);
        } else {
            @file_put_contents(rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'mistudio_google_jwks.json', $raw, LOCK_EX);
        }

        return $decoded['keys'];
    }

    private function cleanEnv(string $value): string
    {
        return trim($value, " \t\n\r\0\x0B\"'");
    }

    private function httpGet(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if (!is_string($body) || $status < 200 || $status >= 300) {
                error_log(sprintf('[ClientGoogleAuth] HTTP GET %s failed: status=%d curl_err=%s', $url, $status, $curlErr));

                return null;
            }

            return $body;
        }

        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
        $body = @file_get_contents($url, false, $ctx);

        return is_string($body) && $body !== '' ? $body : null;
    }

    private function httpPostForm(string $url, string $formBody): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $formBody,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: application/json',
                ],
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if (!is_string($body) || $status < 200 || $status >= 300) {
                error_log(sprintf(
                    '[ClientGoogleAuth] HTTP POST %s failed: status=%d curl_err=%s body=%s',
                    $url,
                    $status,
                    $curlErr,
                    is_string($body) ? substr($body, 0, 300) : 'false',
                ));

                return is_string($body) ? $body : null;
            }

            return $body;
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n",
                'content'       => $formBody,
                'timeout'       => 10,
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);

        return is_string($body) && $body !== '' ? $body : null;
    }

    /**
     * Convierte una llave pública RSA en formato JWK (`n`, `e`) a PEM X.509 SubjectPublicKeyInfo
     * usando codificación ASN.1 DER pura en PHP para validación directa con `openssl_verify`.
     *
     * @param array<string, mixed> $jwk
     */
    private function rsaJwkToPem(array $jwk): ?string
    {
        if (empty($jwk['n']) || empty($jwk['e']) || !is_string($jwk['n']) || !is_string($jwk['e'])) {
            return null;
        }

        $modulus = $this->base64UrlDecode($jwk['n']);
        $exponent = $this->base64UrlDecode($jwk['e']);
        if ($modulus === '' || $exponent === '') {
            return null;
        }

        if ((ord($modulus[0]) & 0x80) !== 0) {
            $modulus = "\x00" . $modulus;
        }
        if ((ord($exponent[0]) & 0x80) !== 0) {
            $exponent = "\x00" . $exponent;
        }

        $rsaPublicKey = $this->asn1Sequence(
            $this->asn1Integer($modulus) . $this->asn1Integer($exponent),
        );

        $rsaOid = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03" . $this->asn1Length(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $spki = $this->asn1Sequence($rsaOid . $bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($spki), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function asn1Sequence(string $content): string
    {
        return "\x30" . $this->asn1Length(strlen($content)) . $content;
    }

    private function asn1Integer(string $content): string
    {
        return "\x02" . $this->asn1Length(strlen($content)) . $content;
    }

    private function asn1Length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $temp = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($temp)) . $temp;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder > 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($input, '-_', '+/'), true);

        return is_string($decoded) ? $decoded : '';
    }
}
