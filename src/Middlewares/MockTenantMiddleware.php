<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Repositories\TenantRepository;
use App\Support\TenantSubscription;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware de tenant SIMULADO (desarrollo).
 *
 * Contrato que cualquier middleware de autenticación futuro (JWT) debe cumplir.
 * Atributos publicados en el Request:
 *   - tenant_id   (int)            ID del negocio. Base de TODO filtro SQL.
 *   - tenant      (array)          Fila completa de `tenants` (branding, contacto).
 *   - user_id     (int|null)       Usuario autenticado (null en modo mock).
 *   - user_role   (string)         'owner' en modo mock.
 *   - auth_source (string)         'mock' | 'jwt'.
 *
 * Resolución del tenant (en orden):
 *   1. Solo development (allow_header_override):
 *      - Query string  ?tenant=lashes   (útil en el navegador sin tocar hosts)
 *      - Cabecera      X-Tenant-Slug    (útil con Postman/curl)
 *   2. Subdominio: lashes.citas.test -> slug "lashes".
 *   3. default_tenant_id (solo development; null en producción) -> http://citas.test
 * Un slug explícito inexistente responde 404: nunca se "cae" a otro tenant.
 */
final class MockTenantMiddleware implements MiddlewareInterface
{
    /**
     * @param array{
     *     base_domain: string,
     *     default_tenant_id: int|null,
     *     allow_header_override: bool,
     *     reserved_subdomains: list<string>
     * } $config
     */
    public function __construct(
        private readonly TenantRepository $tenants,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly array $config,
    ) {
    }

    private const PLATFORM_PREFIXES = [
        '/mistudio', '/registro', '/suscripcion', '/control', '/dossier', '/manual',
        '/login', '/change-password', '/forgot-password', '/reset-password',
        '/auth', '/api/auth', '/api/onboarding', '/api/mp', '/api/platform', '/api/superadmin', '/api/app-version',
        '/api/client-auth/google/start', '/api/client-auth/google/callback',
    ];

    public const RESERVED_ROOT_SEGMENTS = [
        'admin', 'api', 'auth', 'assets', 'uploads', 's',
        'login', 'logout', 'registro', 'suscripcion', 'mistudio', 'dossier', 'manual',
        'control', 'superadmin',
        'change-password', 'forgot-password', 'reset-password',
        'manifest', 'sw', 'static', 'www', 'app', 'mail',
        'favicon', 'robots', 'sitemap', 'well-known',
    ];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $host = strtolower($request->getUri()->getHost());
        $baseDomain = strtolower(ltrim((string) ($this->config['base_domain'] ?? ''), '.'));
        $controlSub = strtolower(trim((string) ($this->config['control_subdomain'] ?? 'control')));
        $isControlHost = $controlSub !== '' && $baseDomain !== '' && $host === ($controlSub . '.' . $baseDomain);

        if ($isControlHost) {
            $request = $request->withAttribute('is_control_host', true);
            if (in_array($path, ['/', '/control', '/control/', '/manifest.webmanifest', '/manifest.json', '/apple-touch-icon.png', '/pwa-icon-180.png', '/pwa-icon-192.png', '/pwa-icon-512.png', '/robots.txt', '/sitemap.xml'], true) || str_starts_with($path, '/pwa-icon/')) {
                return $handler->handle($request);
            }
        }

        // Modo origen único (TENANT_USE_SUBDOMAINS=false): si alguien entra por un enlace antiguo con subdominio
        // (ej. barber.mistudio.style/admin/), redirigir a https://mistudio.style/barber/admin/ para que
        // la PWA instalada funcione 100% en un solo origen sin mostrar la barra negra del navegador.
        $useSubdomains = (bool) ($this->config['use_subdomains'] ?? true);
        if (
            !$useSubdomains
            && !$isControlHost
            && $baseDomain !== ''
            && str_ends_with($host, '.' . $baseDomain)
            && strtoupper($request->getMethod()) === 'GET'
            && !str_starts_with($path, '/api/')
            && !str_starts_with($path, '/auth/')
        ) {
            $subLabels = explode('.', substr($host, 0, -strlen('.' . $baseDomain)));
            $subSlug = strtolower(trim((string) end($subLabels)));
            if ($subSlug !== '' && !in_array($subSlug, $this->config['reserved_subdomains'] ?? [], true)) {
                $scheme = $request->getUri()->getScheme() ?: 'https';
                $cleanPath = $path === '/' ? '' : $path;
                $qs = $request->getUri()->getQuery();
                $target = "{$scheme}://{$baseDomain}/{$subSlug}{$cleanPath}" . ($qs !== '' ? ('?' . $qs) : '');

                return $this->responseFactory->createResponse(302)->withHeader('Location', $target);
            }
        }

        foreach (self::PLATFORM_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $handler->handle($request);
            }
        }

        $slug = $this->resolveSlug($request);

        $tenant = match (true) {
            $slug !== null                          => $this->tenants->findBySlug($slug),
            $this->config['default_tenant_id'] !== null => $this->tenants->findById($this->config['default_tenant_id']),
            default                                 => null,
        };

        if ($tenant === null) {
            // En producción (sin subdominio ni tenant por defecto):
            // - "/" abre el panel principal de suscripción (MiStudio)
            // - "/manifest.webmanifest" y "/pwa-icon/*" sirven el manifest/ícono general de MiStudio
            // - "/admin" redirige al inicio de sesión global (/login)
            if ($slug === null && (in_array($path, ['/', '/manifest.webmanifest', '/manifest.json', '/apple-touch-icon.png', '/pwa-icon-180.png', '/pwa-icon-192.png', '/pwa-icon-512.png', '/robots.txt', '/sitemap.xml'], true) || str_starts_with($path, '/pwa-icon/'))) {
                return $handler->handle($request);
            }
            if ($slug === null && in_array(rtrim($path, '/'), ['/admin', '/admin/login'], true)) {
                return $this->responseFactory->createResponse(302)->withHeader('Location', '/login');
            }

            return $this->tenantNotFound($request, $slug);
        }

        $devRole = 'owner';
        $devPermissions = null;
        if ($this->config['allow_header_override']) {
            $hdrRole = strtolower(trim($request->getHeaderLine('X-Dev-Role')));
            if (in_array($hdrRole, ['admin', 'staff', 'owner'], true)) {
                $devRole = $hdrRole;
            }
            if ($devRole === 'staff') {
                $hdrPerms = trim($request->getHeaderLine('X-Dev-Permissions'));
                $devPermissions = $hdrPerms !== ''
                    ? \App\Repositories\StaffRepository::normalizePermissions(explode(',', $hdrPerms))
                    : \App\Repositories\StaffRepository::DEFAULT_STAFF_PERMISSIONS;
            }
        }

        // Si el negocio está suspendido o vencido, bloquear APIs públicas/clientes de inmediato
        if (str_starts_with($path, '/api/public/') || str_starts_with($path, '/api/client/')) {
            $sub = TenantSubscription::evaluate($tenant);
            if (!$sub['allowed']) {
                $statusCode = $sub['reason'] === 'suspended' ? 403 : 402;
                $errCode = $sub['reason'] === 'suspended' ? 'STUDIO_SUSPENDED' : 'STUDIO_EXPIRED';
                $msg = $sub['reason'] === 'suspended'
                    ? 'Este estudio se encuentra suspendido temporalmente.'
                    : 'Este estudio no está disponible temporalmente.';
                $res = $this->responseFactory->createResponse($statusCode);
                $res->getBody()->write((string) json_encode([
                    'error' => ['code' => $errCode, 'message' => $msg],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

                return $res->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
        }

        $request = $request
            ->withAttribute('tenant_id', (int) $tenant['id'])
            ->withAttribute('tenant', $tenant)
            ->withAttribute('user_id', null)
            ->withAttribute('user_role', $devRole)
            ->withAttribute('staff_permissions', $devPermissions)
            ->withAttribute('auth_source', 'mock');

        return $handler->handle($request);
    }

    private function resolveSlug(ServerRequestInterface $request): ?string
    {
        $path = $request->getUri()->getPath();
        // Cambio de estudio dentro de la PWA instalada sin cambiar el pathname (?studio=slug)
        if (!str_starts_with($path, '/api/')) {
            $studioParam = $request->getQueryParams()['studio'] ?? '';
            $studioParam = is_string($studioParam) ? strtolower(trim($studioParam)) : '';
            if ($studioParam !== '' && preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $studioParam) === 1 && !in_array($studioParam, self::RESERVED_ROOT_SEGMENTS, true)) {
                return $studioParam;
            }
        }

        // Alias retrocompatible /s/{slug}
        if (preg_match('#^/s/([a-z0-9][a-z0-9-]*)(?:/|$)#i', $path, $m)) {
            return strtolower($m[1]);
        }

        // Rutas limpias sin /s/: /{slug}, /{slug}/admin, /{slug}/admin/login, /{slug}/admin/change-password, /{slug}/login
        if (preg_match('#^/([a-z0-9][a-z0-9-]*)(?:/(?:admin(?:/(?:login|change-password))?|login))?/?$#i', $path, $m)) {
            $candidate = strtolower($m[1]);
            if (!in_array($candidate, self::RESERVED_ROOT_SEGMENTS, true)) {
                return $candidate;
            }
        }

        if ($this->config['allow_header_override']) {
            $override = $request->getQueryParams()['tenant'] ?? $request->getHeaderLine('X-Tenant-Slug');
            $override = is_string($override) ? strtolower(trim($override)) : '';
            if ($override !== '') {
                return $override;
            }
        }

        // En llamadas /api/* del SPA, X-Tenant-Slug tiene prioridad sobre el subdominio
        // para permitir cambiar entre estudios dentro de la misma PWA instalada (/{slug} same-origin)
        // sin abrir barras de navegador (Chrome Custom Tabs). OwnerAuthMiddleware valida pertenencia en /api/admin/*.
        if (str_starts_with($path, '/api/')) {
            $hdrSlug = strtolower(trim($request->getHeaderLine('X-Tenant-Slug')));
            if ($hdrSlug !== '' && preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $hdrSlug) === 1) {
                return $hdrSlug;
            }
        }

        $host = strtolower($request->getUri()->getHost());
        $suffix = '.' . $this->config['base_domain'];

        if ($this->config['base_domain'] !== '' && str_ends_with($host, $suffix)) {
            // a.b.citas.test -> se toma la etiqueta inmediata al dominio base ("b").
            $labels = explode('.', substr($host, 0, -strlen($suffix)));
            $slug = (string) end($labels);

            if ($slug !== '' && !in_array($slug, $this->config['reserved_subdomains'], true)) {
                return $slug;
            }
        }

        // Manifest e ícono PWA: permite ?tenant={slug} en producción para instalar cualquier negocio con su propio logo.
        if ($path === '/manifest.webmanifest' || str_starts_with($path, '/pwa-icon/')) {
            $qSlug = $request->getQueryParams()['tenant'] ?? '';
            $qSlug = is_string($qSlug) ? strtolower(trim($qSlug)) : '';
            if ($qSlug !== '' && preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $qSlug) === 1) {
                return $qSlug;
            }
        }

        // Respaldo same-origin por Referer (/{slug} o /s/{slug}) para /manifest.webmanifest o llamadas del SPA.
        $referer = trim($request->getHeaderLine('Referer'));
        if ($referer !== '') {
            $refHost = strtolower((string) (parse_url($referer, PHP_URL_HOST) ?: ''));
            $refPath = (string) (parse_url($referer, PHP_URL_PATH) ?: '');
            if ($refHost === $host) {
                if (preg_match('#^/s/([a-z0-9][a-z0-9-]*)(?:/|$)#i', $refPath, $rm) === 1) {
                    return strtolower($rm[1]);
                }
                if (preg_match('#^/([a-z0-9][a-z0-9-]*)(?:/(?:admin|login))?/?$#i', $refPath, $rm) === 1) {
                    $refSlug = strtolower($rm[1]);
                    if (!in_array($refSlug, self::RESERVED_ROOT_SEGMENTS, true)) {
                        return $refSlug;
                    }
                }
            }
        }

        return null;
    }

    private function tenantNotFound(ServerRequestInterface $request, ?string $slug): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $message = $slug !== null
            ? sprintf('El negocio "%s" no existe.', $slug)
            : 'No se pudo identificar el negocio.';

        $wantsJson = str_starts_with($path, '/api')
            || str_starts_with($path, '/auth')
            || str_contains($request->getHeaderLine('Accept'), 'application/json');

        if ($wantsJson) {
            $response = $this->responseFactory->createResponse(404);
            $response->getBody()->write((string) json_encode(
                ['error' => ['code' => 'TENANT_NOT_FOUND', 'message' => $message]],
                JSON_UNESCAPED_UNICODE,
            ));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        }

        // Si el subdominio o ruta no existe en el navegador:
        // - Si venía a una ruta de Admin / Login (ej. PWA Admin instalada de un estudio eliminado),
        //   mantenerlo en la pantalla de Iniciar sesión (/login) en lugar de abrir la landing pública.
        // - Para cualquier otra ruta o subdominio público inexistente, redirigir al inicio principal.
        $baseDomain = strtolower(ltrim((string) ($this->config['base_domain'] ?? ''), '.'));
        $scheme = $request->getUri()->getScheme() ?: 'https';
        $trimmedPath = rtrim($path, '/');
        $isAdminOrLogin = $trimmedPath === '/admin'
            || str_starts_with($trimmedPath, '/admin/')
            || str_ends_with($trimmedPath, '/admin')
            || $trimmedPath === '/login'
            || str_ends_with($trimmedPath, '/login');

        if ($isAdminOrLogin) {
            $target = $baseDomain !== '' ? "{$scheme}://{$baseDomain}/login" : '/login';
        } else {
            $target = $baseDomain !== '' ? "{$scheme}://{$baseDomain}/" : '/';
        }

        return $this->responseFactory->createResponse(302)->withHeader('Location', $target);
    }
}
