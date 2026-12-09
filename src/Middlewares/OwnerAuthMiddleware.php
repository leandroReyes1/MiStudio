<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Repositories\StaffRepository;
use App\Repositories\TenantRepository;
use App\Services\IdAuthClient;
use App\Support\TenantSubscription;
use DateTimeImmutable;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware de autenticación y autorización para el Panel Administrativo y Operativo de cada estudio.
 *
 * Delegado a ID · Access & Identity (https://id.leanjr.tech):
 *  - Verifica cookie HttpOnly `session` (o Authorization: Bearer) vía `POST /api/v1/auth/verify`.
 *  - Si el access token venció (15 min), renueva automáticamente con `session_refresh` rotando ambas cookies.
 *  - Soporta roles `admin` (dueño con control total) y `staff` (panel operativo limitado),
 *    verificando pertenencia al negocio (`tenants.external_owner_id` o `staff.auth_user_id`) y estado activo.
 */
final class OwnerAuthMiddleware implements MiddlewareInterface
{
    private const ALLOWED_ROLES = ['admin', 'staff', 'owner', 'studio_owner', 'superadmin'];

    public function __construct(
        private readonly IdAuthClient $idAuth,
        private readonly TenantRepository $tenants,
        private readonly StaffRepository $staff,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly string $basePath,
        private readonly string $baseDomain,
        private readonly bool $isProd,
        private readonly string $appUrl = '',
        private readonly bool $useSubdomains = false,
        private readonly string $supportEmail = 'contacto@mistudio.style',
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $isApi = str_starts_with($request->getUri()->getPath(), '/api/');

        // Si el negocio está suspendido o vencido, mostrar bloqueo diferenciado de inmediato
        $earlyTenant = $request->getAttribute('tenant');
        if (is_array($earlyTenant)) {
            $earlySub = TenantSubscription::evaluate($earlyTenant);
            if (!$earlySub['allowed']) {
                return $this->blockedSubscriptionResponse($earlyTenant, $earlySub['reason'], $isApi);
            }
        }

        if (!$this->idAuth->isConfigured()) {
            if ($this->isProd) {
                return $this->jsonError(503, 'El servicio de autenticación ID no está configurado.', 'AUTH_NOT_CONFIGURED');
            }

            // En desarrollo local antes de pegar AUTH_CLIENT_ID / AUTH_CLIENT_SECRET, permite trabajar en modo local.
            return $handler->handle($request);
        }

        $cookiesToSet = [];
        $token = $this->extractAccessToken($request);
        $result = $token !== null ? $this->idAuth->verify($token) : null;

        if ($result !== null && $result['status'] >= 500) {
            return $this->jsonError(503, (string) ($result['data']['error'] ?? 'Servicio de autenticación no disponible.'), 'AUTH_UNAVAILABLE');
        }

        if ($result === null || !$result['ok']) {
            $refreshToken = $this->extractRefreshToken($request);
            if ($refreshToken !== null) {
                $renewed = $this->idAuth->refresh($refreshToken);
                if ($renewed['status'] >= 500) {
                    return $this->jsonError(503, (string) ($renewed['data']['error'] ?? 'Servicio de autenticación no disponible.'), 'AUTH_UNAVAILABLE');
                }
                if ($renewed['ok'] && !empty($renewed['data']['token'])) {
                    $cookiesToSet = $this->buildSessionCookies($request, $renewed['data']);
                    $token = (string) $renewed['data']['token'];
                    $result = $this->idAuth->verify($token);
                } else {
                    $cookiesToSet = $this->buildClearCookies($request);
                }
            }
        }

        if ($result === null || !$result['ok'] || !is_array($result['data']['user'] ?? null)) {
            $resp = $isApi
                ? $this->jsonError(401, 'Sesión expirada o inválida.', 'UNAUTHORIZED')
                : $this->redirect($this->loginUrlFor($request));

            return $this->applyCookies($resp, $cookiesToSet);
        }

        $user = $result['data']['user'];
        $role = (string) ($user['role'] ?? '');
        $authUserId = (string) ($user['id'] ?? $user['sub'] ?? '');

        $reqPath = rtrim($request->getUri()->getPath(), '/');
        $isChangePwRoute = ($reqPath === '/change-password' || str_ends_with($reqPath, '/change-password'));

        if (!empty($user['mustChangePassword']) && !$isChangePwRoute) {
            $resp = $isApi
                ? $this->jsonError(403, 'Debes cambiar tu contraseña primero.', 'MUST_CHANGE_PASSWORD', ['mustChangePassword' => true])
                : $this->redirect($this->changePasswordUrlFor($request));

            return $this->applyCookies($resp, $cookiesToSet);
        }

        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            $resp = $this->jsonError(403, 'No tienes permiso para acceder a este panel.', 'FORBIDDEN');

            return $this->applyCookies($resp, $cookiesToSet);
        }

        // Verificar pertenencia al negocio (salvo superadmin) y estado de suscripción
        $tenant = $request->getAttribute('tenant');
        if (is_array($tenant) && $role !== 'superadmin') {
            $sub = TenantSubscription::evaluate($tenant);
            if (!$sub['allowed']) {
                return $this->applyCookies(
                    $this->blockedSubscriptionResponse($tenant, $sub['reason'], $isApi),
                    $cookiesToSet,
                );
            }

            if ($role === 'staff') {
                $member = $authUserId !== '' ? $this->staff->findByAuthUserId($authUserId) : null;
                $userEmail = strtolower(trim((string) ($user['email'] ?? '')));
                if ($member === null && $userEmail !== '') {
                    $member = $this->staff->findByAuthEmail($userEmail);
                    if ($member !== null && $authUserId !== '' && empty($member['auth_user_id'])) {
                        $this->staff->update((int) $member['tenant_id'], (int) $member['id'], ['auth_user_id' => $authUserId, 'auth_active' => 1]);
                    }
                }

                if ($member === null || (int) ($member['tenant_id'] ?? 0) !== (int) $tenant['id']) {
                    if (!$isApi && $member !== null && !empty($member['tenant_id'])) {
                        $own = $this->tenants->findById((int) $member['tenant_id']);
                        if ($own !== null) {
                            return $this->applyCookies($this->redirect(\App\Support\StudioUrl::adminUrl((string) $own['slug'], $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains, relativeWhenPathMode: true)), $cookiesToSet);
                        }
                    }

                    return $this->applyCookies(
                        $this->jsonError(403, 'Tu cuenta de personal no pertenece a este estudio.', 'TENANT_FORBIDDEN'),
                        $cookiesToSet,
                    );
                }

                if (empty($member['auth_active']) || empty($member['is_active'])) {
                    return $this->applyCookies(
                        $this->jsonError(403, 'Tu acceso al panel ha sido suspendido por el administrador.', 'STAFF_SUSPENDED'),
                        $cookiesToSet,
                    );
                }

                $perms = is_array($member['auth_permissions'] ?? null)
                    ? $member['auth_permissions']
                    : StaffRepository::DEFAULT_STAFF_PERMISSIONS;
                $request = $request
                    ->withAttribute('staff_permissions', $perms)
                    ->withAttribute('staff_member_id', (int) $member['id']);
            } else {
                $tenantOwnerId = (string) ($tenant['external_owner_id'] ?? '');
                $tenantEmail = strtolower(trim((string) ($tenant['owner_email'] ?? '')));
                $userEmail = strtolower(trim((string) ($user['email'] ?? '')));

                if ($tenantOwnerId === '' && $tenantEmail !== '' && $tenantEmail === $userEmail && $authUserId !== '') {
                    $this->tenants->setExternalOwnerId((int) $tenant['id'], $authUserId);
                    $tenantOwnerId = $authUserId;
                }

                $mismatchById = ($tenantOwnerId !== '' && $tenantOwnerId !== $authUserId);
                $mismatchByEmail = ($tenantOwnerId === '' && $tenantEmail !== '' && $tenantEmail !== $userEmail);

                if ($mismatchById || $mismatchByEmail) {
                    $own = $authUserId !== '' ? $this->tenants->findByExternalOwnerId($authUserId) : null;
                    if (!$isApi && $own !== null) {
                        return $this->applyCookies($this->redirect(\App\Support\StudioUrl::adminUrl((string) $own['slug'], $this->appUrl, $this->basePath, $this->baseDomain, $this->useSubdomains, relativeWhenPathMode: true)), $cookiesToSet);
                    }

                    return $this->applyCookies(
                        $this->jsonError(403, 'Esta cuenta no corresponde a este negocio.', 'TENANT_FORBIDDEN'),
                        $cookiesToSet,
                    );
                }
            }
        }

        $request = $request
            ->withAttribute('user_id', $authUserId)
            ->withAttribute('user_role', $role)
            ->withAttribute('auth_user', $user)
            ->withAttribute('auth_token', $token)
            ->withAttribute('auth_source', 'id');

        $response = $handler->handle($request);

        return $this->applyCookies($response, $cookiesToSet);
    }

    private function extractAccessToken(ServerRequestInterface $request): ?string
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

    private function extractRefreshToken(ServerRequestInterface $request): ?string
    {
        $cookies = $request->getCookieParams();
        $val = isset($cookies[IdAuthClient::COOKIE_REFRESH]) ? trim((string) $cookies[IdAuthClient::COOKIE_REFRESH]) : '';

        return $val !== '' ? $val : null;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private function buildSessionCookies(ServerRequestInterface $request, array $data): array
    {
        $maxAge = 12 * 3600;
        if (!empty($data['sessionExpiresAt'])) {
            try {
                $diff = (new DateTimeImmutable((string) $data['sessionExpiresAt']))->getTimestamp() - time();
                if ($diff > 60) {
                    $maxAge = min(12 * 3600, $diff);
                }
            } catch (\Throwable) {
            }
        } elseif (!empty($data['sessionHours'])) {
            $maxAge = min(12 * 3600, (int) floor(max(1, (float) $data['sessionHours']) * 3600));
        }
        $attrs = $this->cookieAttrs($request, $maxAge);
        $out = [];
        if (!empty($data['token'])) {
            $out[] = sprintf('%s=%s; %s', IdAuthClient::COOKIE_ACCESS, rawurlencode((string) $data['token']), $attrs);
        }
        if (!empty($data['refreshToken'])) {
            $out[] = sprintf('%s=%s; %s', IdAuthClient::COOKIE_REFRESH, rawurlencode((string) $data['refreshToken']), $attrs);
        }

        return $out;
    }

    /** @return list<string> */
    private function buildClearCookies(ServerRequestInterface $request): array
    {
        $secure = ($this->isProd || $request->getUri()->getScheme() === 'https') ? '; Secure' : '';
        $hostOnly = 'Path=/; HttpOnly; SameSite=Lax; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT' . $secure;
        $out = [
            sprintf('%s=; %s', IdAuthClient::COOKIE_ACCESS, $hostOnly),
            sprintf('%s=; %s', IdAuthClient::COOKIE_REFRESH, $hostOnly),
        ];

        $attrs = $this->cookieAttrs($request, 0) . '; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        if (str_contains($attrs, 'Domain=')) {
            $out[] = sprintf('%s=; %s', IdAuthClient::COOKIE_ACCESS, $attrs);
            $out[] = sprintf('%s=; %s', IdAuthClient::COOKIE_REFRESH, $attrs);
        }

        return $out;
    }

    private function cookieAttrs(ServerRequestInterface $request, int $maxAge): string
    {
        $secure = $this->isProd || $request->getUri()->getScheme() === 'https';
        $parts = ['Path=/', 'HttpOnly', 'SameSite=Lax', 'Max-Age=' . max(0, $maxAge)];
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

    /** @param list<string> $cookies */
    private function applyCookies(ResponseInterface $response, array $cookies): ResponseInterface
    {
        foreach ($cookies as $cookie) {
            $response = $response->withAddedHeader('Set-Cookie', $cookie);
        }

        return $response;
    }

    private function loginUrlFor(ServerRequestInterface $request): string
    {
        $tenant = $request->getAttribute('tenant');
        $slug = is_array($tenant) && !empty($tenant['slug']) ? (string) $tenant['slug'] : '';

        if ($this->useSubdomains && $slug !== '') {
            $host = strtolower($request->getUri()->getHost());
            $suffix = '.' . strtolower(ltrim($this->baseDomain, '.'));
            // Mantiene el login dentro del scope /admin para que la PWA MiStudio Admin no abra Chrome Custom Tabs.
            $loginPath = ($suffix !== '.' && str_ends_with($host, $suffix))
                ? "{$this->basePath}/admin/login"
                : \App\Support\StudioUrl::adminUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, true) . '/login';
        } else {
            $loginPath = $slug !== '' ? "{$this->basePath}/{$slug}/admin/login" : "{$this->basePath}/admin/login";
        }

        return $loginPath . '?next=' . rawurlencode($this->currentPathWithQuery($request));
    }

    private function changePasswordUrlFor(ServerRequestInterface $request): string
    {
        $tenant = $request->getAttribute('tenant');
        $slug = is_array($tenant) && !empty($tenant['slug']) ? (string) $tenant['slug'] : '';

        if ($this->useSubdomains && $slug !== '') {
            $host = strtolower($request->getUri()->getHost());
            $suffix = '.' . strtolower(ltrim($this->baseDomain, '.'));
            $cpPath = ($suffix !== '.' && str_ends_with($host, $suffix))
                ? "{$this->basePath}/admin/change-password"
                : \App\Support\StudioUrl::adminUrl($slug, $this->appUrl, $this->basePath, $this->baseDomain, true) . '/change-password';
        } else {
            $cpPath = $slug !== '' ? "{$this->basePath}/{$slug}/admin/change-password" : "{$this->basePath}/admin/change-password";
        }

        return $cpPath . '?required=1&next=' . rawurlencode($this->currentPathWithQuery($request));
    }

    private function currentPathWithQuery(ServerRequestInterface $request): string
    {
        $uri = $request->getUri();
        $q = $uri->getQuery();

        return $uri->getPath() . ($q !== '' ? '?' . $q : '');
    }

    private function redirect(string $location): ResponseInterface
    {
        return $this->responseFactory->createResponse(302)->withHeader('Location', $location);
    }

    /** @param array<string, mixed> $tenant */
    private function blockedSubscriptionResponse(array $tenant, string $reason, bool $isApi): ResponseInterface
    {
        $status = $reason === 'suspended' ? 403 : 402;
        if ($isApi) {
            $code = $reason === 'suspended' ? 'SUBSCRIPTION_SUSPENDED' : 'SUBSCRIPTION_EXPIRED';
            $msg = $reason === 'suspended'
                ? 'Tu cuenta fue suspendida por el administrador. Comunícate con soporte al correo ' . $this->supportEmail . '.'
                : 'Tu suscripción ha vencido o tiene un pago pendiente. Renueva tu plan para reactivar tu panel.';

            return $this->jsonError($status, $msg, $code, [
                'reason'        => $reason,
                'support_email' => $this->supportEmail,
            ])->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        $html = TenantSubscription::renderBlockedHtml($tenant, $reason, 'admin', $this->supportEmail);
        $response = $this->responseFactory->createResponse($status);
        $response->getBody()->write($html);

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /** @param array<string, mixed> $extra */
    private function jsonError(int $status, string $message, string $code, array $extra = []): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status);
        $payload = array_merge([
            'error' => $message,
            'code'  => $code,
        ], $extra);
        $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
