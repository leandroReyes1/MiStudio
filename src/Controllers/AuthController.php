<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\StaffRepository;
use App\Repositories\TenantRepository;
use App\Services\IdAuthClient;
use App\Support\TenantSubscription;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Proxy oficial de autenticación de MiStudio hacia ID (https://id.leanjr.tech).
 *
 * Expone el contrato estándar de `auth-client`:
 *   POST /auth/login
 *   POST /auth/logout
 *   POST /auth/logout-all
 *   GET  /auth/me
 *   POST /auth/change-password
 *   POST /auth/forgot-password
 *   POST /auth/reset-password
 *
 * Las credenciales AUTH_CLIENT_ID y AUTH_CLIENT_SECRET viven únicamente en el backend;
 * las sesiones se almacenan en cookies HttpOnly (`session` y `session_refresh`) con rotación automática.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly IdAuthClient $idAuth,
        private readonly TenantRepository $tenants,
        private readonly StaffRepository $staff,
        private readonly string $basePath,
        private readonly string $baseDomain,
        private readonly bool $isProd,
        private readonly string $appUrl = '',
        private readonly bool $useSubdomains = false,
        private readonly string $supportEmail = 'contacto@mistudio.style',
    ) {
    }

    /** POST /auth/login */
    public function login(Request $request, Response $response): Response
    {
        $in = $this->input($request);
        $identifier = trim((string) ($in['identifier'] ?? ''));
        $password = (string) ($in['password'] ?? '');

        if ($identifier === '' || $password === '') {
            return $this->rawJson($response, [
                'error' => 'Ingresa tu correo y contraseña.',
                'code'  => 'MISSING_CREDENTIALS',
            ], 422);
        }

        $res = $this->idAuth->login($identifier, $password);
        if (!$res['ok']) {
            // Si el correo corresponde a un estudio suspendido/vencido, mostrar el mensaje específico en vez de error genérico
            $byEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false
                ? $this->tenants->findByOwnerEmail($identifier)
                : null;
            if ($byEmail !== null) {
                $sub = TenantSubscription::evaluate($byEmail);
                if (!$sub['allowed']) {
                    return $this->blockedLoginResponse($response, $sub['reason']);
                }
            }

            return $this->rawJson($response, $res['data'], $res['status']);
        }

        $data = $res['data'];
        $user = is_array($data['user'] ?? null) ? $data['user'] : [];
        $role = (string) ($user['role'] ?? '');
        [$studio, $permissions] = $this->resolveOwnerStudioAndPermissions($user);

        if ($studio !== null && $role !== 'superadmin') {
            $fullTenant = $this->tenants->findById((int) $studio['id']);
            if ($fullTenant !== null) {
                $sub = TenantSubscription::evaluate($fullTenant);
                if (!$sub['allowed']) {
                    $this->idAuth->logout((string) ($data['refreshToken'] ?? ''), (string) ($data['token'] ?? ''));
                    $suspReason = $this->tenants->getSuspensionReason((int) $fullTenant['id']);

                    return $this->blockedLoginResponse($response, $sub['reason'], $fullTenant, $suspReason);
                }
            }
        }

        $user['permissions'] = $permissions;

        $response = $this->attachSessionCookies($request, $response, $data);

        return $this->rawJson($response, [
            'user'                    => $user,
            'mustChangePassword'      => !empty($user['mustChangePassword']),
            'recommendPasswordChange' => !empty($user['recommendPasswordChange']),
            'studio'                  => $studio,
        ]);
    }

    /** POST /auth/refresh y /api/auth/refresh */
    public function refresh(Request $request, Response $response): Response
    {
        if (!$this->idAuth->isConfigured()) {
            return $this->rawJson($response, [
                'error' => 'Autenticación central ID no configurada.',
                'code'  => 'UNAUTHORIZED',
            ], 401);
        }

        $refreshToken = $this->extractRefreshToken($request);
        if ($refreshToken === null) {
            $response = $this->clearSessionCookies($request, $response);

            return $this->rawJson($response, [
                'error' => 'No hay sesión activa para renovar.',
                'code'  => 'NO_REFRESH_TOKEN',
            ], 401);
        }

        $res = $this->idAuth->refresh($refreshToken);
        if (!$res['ok'] || empty($res['data']['token'])) {
            $response = $this->clearSessionCookies($request, $response);

            return $this->rawJson($response, $res['data'], $res['status'] >= 400 ? $res['status'] : 401);
        }

        $response = $this->attachSessionCookies($request, $response, $res['data']);
        $user = is_array($res['data']['user'] ?? null) ? $res['data']['user'] : null;
        $studio = null;
        if ($user !== null) {
            [$studio, $permissions] = $this->resolveOwnerStudioAndPermissions($user);
            $user['permissions'] = $permissions;
        }

        return $this->rawJson($response, [
            'ok'     => true,
            'user'   => $user,
            'studio' => $studio,
        ]);
    }

    /** POST /auth/logout */
    public function logout(Request $request, Response $response): Response
    {
        $access = $this->extractAccessToken($request);
        $refresh = $this->extractRefreshToken($request);

        if ($this->idAuth->isConfigured() && ($access !== null || $refresh !== null)) {
            $this->idAuth->logout($refresh, $access);
        }

        $response = $this->clearSessionCookies($request, $response);

        return $this->rawJson($response, ['message' => 'Sesión cerrada']);
    }

    /** POST /auth/logout-all */
    public function logoutAll(Request $request, Response $response): Response
    {
        [$ok, $session, $response] = $this->authenticateAndRefresh($request, $response);
        if (!$ok) {
            return $this->rawJson($response, $session['body'], $session['status']);
        }

        $res = $this->idAuth->logoutAll((string) $session['token']);
        $response = $this->clearSessionCookies($request, $response);

        return $this->rawJson($response, $res['data'], $res['status']);
    }

    /** GET /auth/me y /api/auth/me */
    public function me(Request $request, Response $response): Response
    {
        [$ok, $session, $response] = $this->authenticateAndRefresh($request, $response);
        if (!$ok) {
            return $this->rawJson($response, $session['body'], $session['status']);
        }

        $user = $session['user'];
        // Hidrata perfil completo desde GET /api/v1/auth/me para incluir recoveryEmail actualizado
        $freshMe = $this->idAuth->me((string) $session['token']);
        if ($freshMe['ok'] && is_array($freshMe['data']['user'] ?? null)) {
            $user = array_merge($user, $freshMe['data']['user']);
        }

        [$studio, $permissions] = $this->resolveOwnerStudioAndPermissions($user);
        $user['permissions'] = $permissions;

        return $this->rawJson($response, [
            'user'   => $user,
            'studio' => $studio,
        ]);
    }

    /** POST /auth/change-password */
    public function changePassword(Request $request, Response $response): Response
    {
        [$ok, $session, $response] = $this->authenticateAndRefresh($request, $response);
        if (!$ok) {
            return $this->rawJson($response, $session['body'], $session['status']);
        }

        $in = $this->input($request);
        $current = (string) ($in['currentPassword'] ?? '');
        $next = (string) ($in['newPassword'] ?? '');

        if ($current === '' || strlen($next) < 8) {
            return $this->rawJson($response, [
                'error' => 'Ingresa tu contraseña actual y una nueva contraseña de al menos 8 caracteres.',
                'code'  => 'VALIDATION_ERROR',
            ], 422);
        }

        $res = $this->idAuth->changePassword((string) $session['token'], $current, $next);

        return $this->rawJson($response, $res['data'], $res['status']);
    }

    /** POST /auth/request-email-change y /api/auth/request-email-change */
    public function requestEmailChange(Request $request, Response $response): Response
    {
        [$ok, $session, $response] = $this->authenticateAndRefresh($request, $response);
        if (!$ok) {
            return $this->rawJson($response, $session['body'], $session['status']);
        }

        $in = $this->input($request);
        $newEmail = strtolower(trim((string) ($in['newEmail'] ?? '')));
        $currentPassword = (string) ($in['currentPassword'] ?? '');
        $sendTo = (string) ($in['sendTo'] ?? 'new_email');
        if (!in_array($sendTo, ['new_email', 'recovery_email'], true)) {
            $sendTo = 'new_email';
        }

        if ($newEmail === '' || filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false || $currentPassword === '') {
            return $this->rawJson($response, [
                'error' => 'Ingresa un nuevo correo válido y tu contraseña actual.',
                'code'  => 'VALIDATION_ERROR',
            ], 422);
        }

        $res = $this->idAuth->requestEmailChange((string) $session['token'], $newEmail, $currentPassword, $sendTo);

        return $this->rawJson($response, $res['data'], $res['status']);
    }

    /** POST /auth/confirm-email-change y /api/auth/confirm-email-change */
    public function confirmEmailChange(Request $request, Response $response): Response
    {
        [$ok, $session, $response] = $this->authenticateAndRefresh($request, $response);
        if (!$ok) {
            return $this->rawJson($response, $session['body'], $session['status']);
        }

        $in = $this->input($request);
        $code = preg_replace('/\D+/', '', (string) ($in['code'] ?? '')) ?? '';

        if (strlen($code) !== 6) {
            return $this->rawJson($response, [
                'error' => 'Ingresa el código numérico de 6 dígitos.',
                'code'  => 'VALIDATION_ERROR',
            ], 422);
        }

        $res = $this->idAuth->confirmEmailChange((string) $session['token'], $code);

        // Sincroniza el correo actualizado en la ficha local de MiStudio (tenant o staff)
        if ($res['ok'] && is_array($res['data']['user'] ?? null)) {
            $updatedUser = $res['data']['user'];
            $newEmail = strtolower(trim((string) ($updatedUser['email'] ?? '')));
            $authId = (string) ($updatedUser['id'] ?? $session['user']['id'] ?? $session['user']['sub'] ?? '');
            $role = (string) ($updatedUser['role'] ?? $session['user']['role'] ?? '');

            if ($newEmail !== '' && $authId !== '') {
                if ($role === 'staff') {
                    $member = $this->staff->findByAuthUserId($authId);
                    if ($member !== null) {
                        $this->staff->update((int) $member['tenant_id'], (int) $member['id'], ['auth_email' => $newEmail]);
                    }
                } else {
                    $tenant = $this->tenants->findByExternalOwnerId($authId);
                    if ($tenant !== null) {
                        $this->tenants->updateOwnerEmail((int) $tenant['id'], $newEmail);
                    }
                }
            }
        }

        return $this->rawJson($response, $res['data'], $res['status']);
    }

    /** PATCH /auth/recovery-email y /api/auth/recovery-email */
    public function updateRecoveryEmail(Request $request, Response $response): Response
    {
        [$ok, $session, $response] = $this->authenticateAndRefresh($request, $response);
        if (!$ok) {
            return $this->rawJson($response, $session['body'], $session['status']);
        }

        $in = $this->input($request);
        $recoveryEmail = strtolower(trim((string) ($in['recoveryEmail'] ?? '')));
        $currentPassword = (string) ($in['currentPassword'] ?? '');

        if ($recoveryEmail === '' || filter_var($recoveryEmail, FILTER_VALIDATE_EMAIL) === false || $currentPassword === '') {
            return $this->rawJson($response, [
                'error' => 'Ingresa un correo de recuperación válido y tu contraseña actual.',
                'code'  => 'VALIDATION_ERROR',
            ], 422);
        }

        $res = $this->idAuth->updateRecoveryEmail((string) $session['token'], $recoveryEmail, $currentPassword);

        return $this->rawJson($response, $res['data'], $res['status']);
    }

    /** POST /auth/forgot-password */
    public function forgotPassword(Request $request, Response $response): Response
    {
        $in = $this->input($request);
        $email = trim((string) ($in['email'] ?? ''));
        $useRecoveryEmail = filter_var($in['useRecoveryEmail'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($email === '') {
            return $this->rawJson($response, [
                'error' => 'Escribe tu correo electrónico.',
                'code'  => 'VALIDATION_ERROR',
            ], 422);
        }

        $res = $this->idAuth->forgotPassword($email, $useRecoveryEmail);

        return $this->rawJson($response, $res['data'], $res['status']);
    }

    /** POST /auth/reset-password */
    public function resetPassword(Request $request, Response $response): Response
    {
        $in = $this->input($request);
        $token = trim((string) ($in['token'] ?? ''));
        $next = (string) ($in['newPassword'] ?? '');

        if ($token === '' || strlen($next) < 8) {
            return $this->rawJson($response, [
                'error' => 'Token inválido o nueva contraseña menor a 8 caracteres.',
                'code'  => 'VALIDATION_ERROR',
            ], 422);
        }

        $res = $this->idAuth->resetPassword($token, $next);

        return $this->rawJson($response, $res['data'], $res['status']);
    }

    // ------------------------------------------------------------------ Helpers reutilizables

    /**
     * Valida access token; si venció, rota con refresh token y revalida.
     *
     * @return array{0: bool, 1: array<string, mixed>, 2: Response}
     */
    private function authenticateAndRefresh(Request $request, Response $response): array
    {
        if (!$this->idAuth->isConfigured()) {
            return [false, [
                'status' => 401,
                'body'   => ['error' => 'Autenticación central ID no configurada.', 'code' => 'UNAUTHORIZED'],
            ], $response];
        }

        $token = $this->extractAccessToken($request);
        $result = $token !== null ? $this->idAuth->verify($token) : null;

        if ($result !== null && $result['status'] >= 500) {
            return [false, [
                'status' => 503,
                'body'   => ['error' => $result['data']['error'] ?? 'Servicio de autenticación no disponible.', 'code' => 'AUTH_UNAVAILABLE'],
            ], $response];
        }

        if ($result === null || !$result['ok']) {
            $refreshToken = $this->extractRefreshToken($request);
            if ($refreshToken !== null) {
                $renewed = $this->idAuth->refresh($refreshToken);
                if ($renewed['status'] >= 500) {
                    return [false, [
                        'status' => 503,
                        'body'   => ['error' => $renewed['data']['error'] ?? 'Servicio de autenticación no disponible.', 'code' => 'AUTH_UNAVAILABLE'],
                    ], $response];
                }
                if ($renewed['ok'] && !empty($renewed['data']['token'])) {
                    $response = $this->attachSessionCookies($request, $response, $renewed['data']);
                    $token = (string) $renewed['data']['token'];
                    $result = $this->idAuth->verify($token);
                } else {
                    $response = $this->clearSessionCookies($request, $response);
                }
            }
        }

        if ($result === null || !$result['ok'] || !is_array($result['data']['user'] ?? null)) {
            return [false, [
                'status' => 401,
                'body'   => ['error' => 'Sesión expirada o inválida.', 'code' => 'UNAUTHORIZED'],
            ], $response];
        }

        return [true, [
            'user'  => $result['data']['user'],
            'token' => $token,
        ], $response];
    }

    /**
     * Busca el negocio y permisos granulares asociados al usuario autenticado en ID.
     *
     * @param array<string, mixed> $user
     * @return array{0: array<string, mixed>|null, 1: list<string>}
     */
    private function resolveOwnerStudioAndPermissions(array $user): array
    {
        $authId = isset($user['id']) ? (string) $user['id'] : (isset($user['sub']) ? (string) $user['sub'] : '');
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $role = (string) ($user['role'] ?? '');
        $tenant = null;
        $permissions = array_merge(StaffRepository::ALL_STAFF_PERMISSIONS, ['staff', 'settings']);

        if ($role === 'staff') {
            $member = $authId !== '' ? $this->staff->findByAuthUserId($authId) : null;
            if ($member === null && $email !== '') {
                $member = $this->staff->findByAuthEmail($email);
                if ($member !== null && $authId !== '' && empty($member['auth_user_id'])) {
                    $this->staff->update((int) $member['tenant_id'], (int) $member['id'], ['auth_user_id' => $authId, 'auth_active' => 1]);
                }
            }
            if ($member !== null && !empty($member['tenant_id'])) {
                $tenant = $this->tenants->findById((int) $member['tenant_id']);
                $permissions = is_array($member['auth_permissions'] ?? null)
                    ? $member['auth_permissions']
                    : StaffRepository::DEFAULT_STAFF_PERMISSIONS;
            } else {
                $permissions = [];
            }
        } else {
            $tenant = $authId !== '' ? $this->tenants->findByExternalOwnerId($authId) : null;
            if ($tenant === null && $email !== '') {
                $tenant = $this->tenants->findByOwnerEmail($email);
                if ($tenant !== null && $authId !== '' && empty($tenant['external_owner_id'])) {
                    $this->tenants->setExternalOwnerId((int) $tenant['id'], $authId);
                }
            }
        }

        if ($tenant === null) {
            return [null, $permissions];
        }

        $slug = (string) $tenant['slug'];

        return [[
            'id'                  => (int) $tenant['id'],
            'slug'                => $slug,
            'name'                => (string) $tenant['name'],
            'subscription_status' => (string) ($tenant['subscription_status'] ?? 'active'),
            'admin_url'           => \App\Support\StudioUrl::adminUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains, relativeWhenPathMode: true),
            'public_url'          => \App\Support\StudioUrl::publicUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains, relativeWhenPathMode: true),
        ], $permissions];
    }

    private function extractAccessToken(Request $request): ?string
    {
        $auth = $request->getHeaderLine('Authorization');
        if (str_starts_with($auth, 'Bearer ')) {
            $t = trim(substr($auth, 7));
            if ($t !== '') {
                return $t;
            }
        }

        $cookies = $request->getCookieParams();
        $val = isset($cookies[IdAuthClient::COOKIE_ACCESS]) ? trim((string) $cookies[IdAuthClient::COOKIE_ACCESS]) : '';

        return $val !== '' ? $val : null;
    }

    private function extractRefreshToken(Request $request): ?string
    {
        $cookies = $request->getCookieParams();
        $val = isset($cookies[IdAuthClient::COOKIE_REFRESH]) ? trim((string) $cookies[IdAuthClient::COOKIE_REFRESH]) : '';

        return $val !== '' ? $val : null;
    }

    /** @param array<string, mixed> $data */
    private function attachSessionCookies(Request $request, Response $response, array $data): Response
    {
        $access = (string) ($data['token'] ?? '');
        $refresh = (string) ($data['refreshToken'] ?? '');
        $maxAge = 12 * 3600;
        if (!empty($data['sessionExpiresAt'])) {
            try {
                $diff = (new DateTimeImmutable((string) $data['sessionExpiresAt']))->getTimestamp() - time();
                if ($diff > 60) {
                    $maxAge = min(12 * 3600, $diff);
                }
            } catch (\Throwable) {
                // fallback a 12h
            }
        } elseif (!empty($data['sessionHours'])) {
            $maxAge = min(12 * 3600, (int) floor(max(1, (float) $data['sessionHours']) * 3600));
        }
        $attrs = $this->cookieAttrs($request, $maxAge);

        if ($access !== '') {
            $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=%s; %s', IdAuthClient::COOKIE_ACCESS, rawurlencode($access), $attrs));
        }
        if ($refresh !== '') {
            $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=%s; %s', IdAuthClient::COOKIE_REFRESH, rawurlencode($refresh), $attrs));
        }

        return $response;
    }

    private function clearSessionCookies(Request $request, Response $response): Response
    {
        $secure = ($this->isProd || $request->getUri()->getScheme() === 'https') ? '; Secure' : '';
        $expired = 'Path=/; HttpOnly; SameSite=Lax; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT' . $secure;

        // Borra versión host-only
        $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=; %s', IdAuthClient::COOKIE_ACCESS, $expired));
        $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=; %s', IdAuthClient::COOKIE_REFRESH, $expired));

        // Borra versión compartida por dominio cuando aplica
        $attrs = $this->cookieAttrs($request, 0) . '; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        if (str_contains($attrs, 'Domain=')) {
            $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=; %s', IdAuthClient::COOKIE_ACCESS, $attrs));
            $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=; %s', IdAuthClient::COOKIE_REFRESH, $attrs));
        }

        return $response;
    }

    private function cookieAttrs(Request $request, int $maxAge): string
    {
        $secure = $this->isProd || $request->getUri()->getScheme() === 'https';
        $parts = [
            'Path=/',
            'HttpOnly',
            'SameSite=Lax',
            'Max-Age=' . max(0, $maxAge),
        ];
        if ($secure) {
            $parts[] = 'Secure';
        }

        $host = strtolower($request->getUri()->getHost());
        $domain = strtolower(ltrim($this->baseDomain, '.'));
        if ($domain !== '' && str_contains($domain, '.') && ($host === $domain || str_ends_with($host, '.' . $domain))) {
            $parts[] = 'Domain=.' . $domain;
        }

        return implode('; ', $parts);
    }

    /** @param array<string, mixed>|null $tenant */
    private function blockedLoginResponse(Response $response, string $reason, ?array $tenant = null, ?string $suspensionReason = null): Response
    {
        $ownerEmail = trim((string) ($tenant['owner_email'] ?? ''));
        $renewUrl = 'https://mistudio.style/?renew=1' . ($ownerEmail !== '' ? '&email=' . rawurlencode($ownerEmail) : '');

        // Si fue suspendido automáticamente por vencimiento de pago (sin motivo manual de Control), ofrecer renovación
        $isExpiredByDate = false;
        if ($tenant !== null && !empty($tenant['subscription_expires_at'])) {
            try {
                $isExpiredByDate = new \DateTimeImmutable((string) $tenant['subscription_expires_at']) < new \DateTimeImmutable('now');
            } catch (\Throwable) {
            }
        }

        if ($reason === 'suspended' && ($suspensionReason !== null || !$isExpiredByDate)) {
            $msg = 'Tu cuenta se encuentra suspendida.';
            if ($suspensionReason !== null && $suspensionReason !== '') {
                $msg .= ' Motivo: ' . $suspensionReason . '.';
            }
            $msg .= ' Comunícate a ' . $this->supportEmail . ' para revisar tu caso y valorar la reactivación.';

            return $this->rawJson($response, [
                'error'             => $msg,
                'code'              => 'ACCOUNT_SUSPENDED',
                'reason'            => 'suspended',
                'suspension_reason' => $suspensionReason,
                'support_email'     => $this->supportEmail,
            ], 403);
        }

        return $this->rawJson($response, [
            'error'     => 'Tu cuenta está suspendida por falta de pago. Suscríbete o renueva tu plan en mistudio.style para reactivar tu panel.',
            'code'      => 'SUBSCRIPTION_EXPIRED',
            'reason'    => 'expired',
            'renew_url' => $renewUrl,
        ], 402);
    }

    /** @param array<string, mixed> $payload */
    private function rawJson(Response $response, array $payload, int $status = 200): Response
    {
        $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
