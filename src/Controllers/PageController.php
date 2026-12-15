<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\TenantRepository;
use App\Support\AppVersion;
use App\Support\TenantSubscription;
use App\Support\View;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Sirve las dos SPA ligeras (Alpine.js) que consumen la API. */
final class PageController extends Controller
{
    /** Slugs de prueba/demo excluidos de sitemap.xml y marcados como noindex, nofollow. */
    private const DEFAULT_NOINDEX_SLUGS = ['barber', 'demo', 'prueba', 'test', 'staging'];

    /** @param array<string, mixed> $settings */
    public function __construct(
        private readonly View $view,
        private readonly array $settings,
        private readonly ?TenantRepository $tenants = null,
    ) {
    }

    /** GET / (en producción) y alias /mistudio, /registro, /suscripcion */
    public function onboarding(Request $request, Response $response): Response
    {
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
        $isProd = ($this->settings['app']['env'] ?? 'production') === 'production';
        $reqPath = rtrim($request->getUri()->getPath(), '/');

        // En producción el panel principal vive únicamente en https://mistudio.style/
        if ($isProd && in_array($reqPath, ['/mistudio', '/registro', '/suscripcion'], true)) {
            $q = $request->getUri()->getQuery();
            $target = ($basePath !== '' ? rtrim($basePath, '/') : '') . '/' . ($q !== '' ? '?' . $q : '');

            return $response->withStatus(301)->withHeader('Location', $target);
        }

        $appUrl = (string) ($this->settings['app']['url'] ?? '');
        $seo = $this->buildOnboardingSeo($request);

        return $this->view->render($response, 'onboarding/index', [
            'title'       => $seo['title'],
            'seo'         => $seo,
            'tenant'      => [
                'name'            => 'MiStudio',
                'slug'            => 'mistudio',
                'primary_color'   => '#C5A880',
                'secondary_color' => '#FAF8F5',
                'theme_mode'      => 'light',
                'logo_url'        => null,
            ],
            'basePath'    => $basePath,
            'tenantParam' => null,
            'tenantQuery' => '',
            'appConfig'   => [
                'basePath'    => $basePath,
                'appUrl'      => $appUrl,
                'tenantParam' => null,
                'tenantSlug'  => null,
                'scope'       => 'onboarding',
                'currency'    => $this->settings['app']['currency'],
                'locale'      => 'es-MX',
                'mpPublicKey' => $this->settings['mp']['public_key'] ?? '',
                'mpIsSandbox' => str_starts_with((string) ($this->settings['mp']['public_key'] ?? ''), 'TEST-')
                    || str_starts_with((string) ($this->settings['mp']['access_token'] ?? ''), 'TEST-')
                    || (trim((string) ($this->settings['mp']['test_payer_email'] ?? '')) !== ''
                        && !str_starts_with(trim((string) ($this->settings['mp']['test_payer_email'] ?? '')), '<')),
                'appVersion'     => AppVersion::current()['version'],
                'appCommitCount' => AppVersion::current()['commit_count'],
                'useSubdomains'  => (bool) ($this->settings['tenant']['use_subdomains'] ?? false),
                'baseDomain'     => (string) ($this->settings['tenant']['base_domain'] ?? ''),
            ],
        ]);
    }

    /** GET /dossier · Dossier comercial interactivo e imprimible a PDF */
    public function dossier(Request $request, Response $response): Response
    {
        return $this->renderDocPage(
            $request,
            $response,
            view: 'docs/dossier',
            title: 'Dossier Digital · MiStudio',
            description: 'Conoce la plataforma todo en uno de MiStudio: subdominio propio, app PWA, agenda inteligente cada 15 min, Mercado Pago, efectivo/transferencia, tarjetas de lealtad QR, membresías, chat, llamadas con altavoz y reseñas.',
            canonicalPath: '/dossier',
            indexable: true,
        );
    }

    /** GET /manual/admin (y alias /manual) · Manual de Uso operativo para Dueños y Equipo (Staff) */
    public function adminManual(Request $request, Response $response): Response
    {
        return $this->renderDocPage(
            $request,
            $response,
            view: 'docs/manual_admin',
            title: 'Manual de Uso · Panel Admin y Equipo · MiStudio',
            description: 'Guía paso a paso del Panel Administrativo de MiStudio para dueños y equipo: configuración inicial, servicios, horarios, Mercado Pago, efectivo y transferencia, agenda, clientes, chat, llamadas, lealtad QR, membresías y tienda.',
            canonicalPath: '/manual/admin',
            indexable: false,
        );
    }

    private function renderDocPage(
        Request $request,
        Response $response,
        string $view,
        string $title,
        string $description,
        string $canonicalPath,
        bool $indexable,
    ): Response {
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
        $appUrl = rtrim((string) ($this->settings['app']['url'] ?? 'https://mistudio.style'), '/');
        $query = $request->getQueryParams();
        $fromAdmin = ($query['from'] ?? '') === 'admin';
        $tenantParam = isset($query['tenant']) && is_string($query['tenant']) && trim($query['tenant']) !== ''
            ? trim($query['tenant'])
            : null;
        $tenantQs = $tenantParam !== null ? ('?tenant=' . rawurlencode($tenantParam)) : '';

        $backUrl = $fromAdmin
            ? ($basePath . '/admin' . $tenantQs . '#settings')
            : ($basePath . '/');
        $backLabel = $fromAdmin ? 'Volver al panel' : 'Volver a MiStudio';

        $origin = $this->requestOrigin($request);
        $baseDomain = strtolower(ltrim((string) ($this->settings['tenant']['base_domain'] ?? ''), '.'));
        $host = strtolower($request->getUri()->getHost());
        $isSubdomain = $baseDomain !== '' && str_ends_with($host, '.' . $baseDomain);
        $canonicalOrigin = $isSubdomain ? ('https://' . $baseDomain) : $origin;
        $joinUrl = $isSubdomain ? ('https://' . $baseDomain . '/#planes') : ($basePath . '/#planes');

        return $this->view->render($response, $view, [
            'title'       => $title,
            'fromAdmin'   => $fromAdmin,
            'backUrl'     => $backUrl,
            'backLabel'   => $backLabel,
            'joinUrl'     => $joinUrl,
            'tenantQs'    => $tenantQs,
            'seo'         => [
                'title'        => $title,
                'description'  => $description,
                'robots'       => $indexable ? 'index, follow' : 'noindex, nofollow',
                'googlebot'    => $indexable ? 'index, follow' : 'noindex, nofollow',
                'canonical'    => $indexable ? ($canonicalOrigin . $basePath . $canonicalPath) : null,
                'og_type'      => 'website',
                'site_name'    => 'MiStudio',
                'og_title'     => $title,
                'og_desc'      => $description,
                'image'        => $this->brandOgImage($request),
                'image_width'  => 1200,
                'image_height' => 630,
                'image_alt'    => 'MiStudio',
                'favicon'      => null,
                'json_ld'      => null,
            ],
            'tenant'      => [
                'name'            => 'MiStudio',
                'slug'            => 'mistudio',
                'primary_color'   => '#C8AA7E',
                'secondary_color' => '#F6F5F2',
                'theme_mode'      => 'light',
                'logo_url'        => null,
            ],
            'basePath'    => $basePath,
            'tenantParam' => $tenantParam,
            'tenantQuery' => $tenantQs,
            'appConfig'   => [
                'basePath'       => $basePath,
                'appUrl'         => $appUrl,
                'tenantParam'    => $tenantParam,
                'tenantSlug'     => null,
                'scope'          => 'docs',
                'currency'       => $this->settings['app']['currency'],
                'locale'         => 'es-MX',
                'appVersion'     => AppVersion::current()['version'],
                'appCommitCount' => AppVersion::current()['commit_count'],
                'useSubdomains'  => (bool) ($this->settings['tenant']['use_subdomains'] ?? false),
                'baseDomain'     => (string) ($this->settings['tenant']['base_domain'] ?? ''),
            ],
        ]);
    }

    /** GET /api/app-version (sin caché, para detectar nuevas actualizaciones tras git pull en el VPS) */
    public function appVersion(Request $request, Response $response): Response
    {
        $info = AppVersion::current();
        $response->getBody()->write((string) json_encode(['data' => $info], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader('Expires', '0');
    }

    /** GET / y /s/{slug} */
    public function portal(Request $request, Response $response): Response
    {
        if ($request->getAttribute('is_control_host') === true) {
            return $this->superadmin($request, $response);
        }

        $tenant = $request->getAttribute('tenant');
        if ($tenant === null) {
            return $this->onboarding($request, $response);
        }

        $sub = TenantSubscription::evaluate($tenant);
        if (!$sub['allowed']) {
            return $this->renderBlocked($response, $tenant, $sub['reason'], 'portal');
        }

        return $this->view->render($response, 'portal/index', $this->shared($request, 'Reserva tu cita', 'portal'));
    }

    /** GET / en control.mistudio.style (y /control en desarrollo) */
    public function superadmin(Request $request, Response $response): Response
    {
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
        $appUrl = (string) ($this->settings['app']['url'] ?? '');
        $isProd = ($this->settings['app']['env'] ?? 'production') === 'production';
        $useSubdomains = (bool) ($this->settings['tenant']['use_subdomains'] ?? false);
        $baseDomain = strtolower(ltrim((string) ($this->settings['tenant']['base_domain'] ?? ''), '.'));
        $controlSub = strtolower(trim((string) ($this->settings['superadmin']['subdomain'] ?? 'control')));

        if ($isProd && $useSubdomains && $baseDomain !== '' && $controlSub !== '' && $request->getAttribute('is_control_host') !== true) {
            return $response->withStatus(302)->withHeader('Location', 'https://' . $controlSub . '.' . $baseDomain . '/');
        }

        return $this->view->render($response, 'superadmin/index', [
            'title'       => 'Control · MiStudio',
            'seo'         => [
                'title'       => 'Control · MiStudio',
                'description' => 'Panel privado de administración de MiStudio.',
                'robots'      => 'noindex, nofollow',
                'canonical'   => null,
                'og_type'     => 'website',
                'site_name'   => 'MiStudio',
                'image'       => $this->brandOgImage($request),
                'image_width' => 1200,
                'image_height'=> 630,
                'image_alt'   => 'MiStudio',
                'favicon'     => null,
                'json_ld'     => null,
            ],
            'tenant'      => [
                'name'            => 'MiStudio Control',
                'slug'            => 'control',
                'primary_color'   => '#C5A880',
                'secondary_color' => '#141416',
                'theme_mode'      => 'dark',
                'logo_url'        => null,
            ],
            'basePath'    => $basePath,
            'tenantParam' => null,
            'tenantQuery' => '',
            'appConfig'   => [
                'basePath'       => $basePath,
                'appUrl'         => $appUrl,
                'tenantParam'    => null,
                'tenantSlug'     => null,
                'scope'          => 'superadmin',
                'currency'       => $this->settings['app']['currency'],
                'locale'         => 'es-MX',
                'isProd'         => $isProd,
                'appVersion'     => AppVersion::current()['version'],
                'appCommitCount' => AppVersion::current()['commit_count'],
                'useSubdomains'  => (bool) ($this->settings['tenant']['use_subdomains'] ?? false),
                'baseDomain'     => (string) ($this->settings['tenant']['base_domain'] ?? ''),
                'mpIsSandbox'    => str_starts_with((string) ($this->settings['mp']['public_key'] ?? ''), 'TEST-')
                    || str_starts_with((string) ($this->settings['mp']['access_token'] ?? ''), 'TEST-'),
            ],
        ]);
    }

    /** @param array<string, mixed> $tenant */
    private function renderBlocked(Response $response, array $tenant, string $reason, string $audience): Response
    {
        $supportEmail = (string) ($this->settings['mail']['from_address'] ?? 'contacto@mistudio.style');
        $html = TenantSubscription::renderBlockedHtml($tenant, $reason, $audience, $supportEmail);
        $status = $reason === 'suspended' ? 403 : 402;
        $response->getBody()->write($html);

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /** GET /admin y /s/{slug}/admin */
    public function admin(Request $request, Response $response): Response
    {
        $tenant = $request->getAttribute('tenant');
        if (is_array($tenant)) {
            $sub = TenantSubscription::evaluate($tenant);
            if (!$sub['allowed']) {
                return $this->renderBlocked($response, $tenant, $sub['reason'], 'admin');
            }
        }

        return $this->view->render($response, 'admin/index', $this->shared($request, 'Panel', 'admin'));
    }

    /** GET /login y /s/{slug}/login */
    public function login(Request $request, Response $response): Response
    {
        $tenant = $request->getAttribute('tenant');
        if (is_array($tenant)) {
            $sub = TenantSubscription::evaluate($tenant);
            if (!$sub['allowed']) {
                return $this->renderBlocked($response, $tenant, $sub['reason'], 'admin');
            }
        }

        return $this->view->render($response, 'auth/login', $this->authViewData($request, 'Iniciar sesión · MiStudio'));
    }

    /** GET /change-password */
    public function changePassword(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'auth/change_password', $this->authViewData($request, 'Cambiar contraseña · MiStudio'));
    }

    /** GET /forgot-password */
    public function forgotPassword(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'auth/forgot_password', $this->authViewData($request, 'Recuperar contraseña · MiStudio'));
    }

    /** GET /reset-password */
    public function resetPassword(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'auth/reset_password', $this->authViewData($request, 'Restablecer contraseña · MiStudio'));
    }

    /** @return array<string, mixed> */
    private function authViewData(Request $request, string $title): array
    {
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
        $tenant = $request->getAttribute('tenant');
        $studioTenant = is_array($tenant) ? $tenant : [
            'name'            => 'MiStudio',
            'slug'            => '',
            'primary_color'   => '#C5A880',
            'secondary_color' => '#FAF8F5',
            'theme_mode'      => 'light',
            'logo_url'        => null,
        ];

        $seo = is_array($tenant)
            ? $this->buildTenantSeo($request, $tenant, 'auth', $title)
            : [
                'title'        => $title,
                'description'  => 'Inicia sesión en tu Panel Administrativo de MiStudio.',
                'robots'       => 'noindex, nofollow',
                'canonical'    => null,
                'og_type'      => 'website',
                'site_name'    => 'MiStudio',
                'image'        => $this->brandOgImage($request),
                'image_width'  => 1200,
                'image_height' => 630,
                'image_alt'    => 'MiStudio',
                'favicon'      => null,
                'json_ld'      => null,
            ];

        return [
            'title'       => $title,
            'seo'         => $seo,
            'tenant'      => $studioTenant,
            'studioName'  => is_array($tenant) ? (string) $tenant['name'] : null,
            'studioSlug'  => is_array($tenant) ? (string) $tenant['slug'] : null,
            'basePath'    => $basePath,
            'tenantParam' => null,
            'tenantQuery' => '',
            'appConfig'   => [
                'basePath'    => $basePath,
                'tenantParam' => null,
                'tenantSlug'  => is_array($tenant) ? (string) $tenant['slug'] : null,
                'scope'       => 'auth',
                'currency'    => $this->settings['app']['currency'],
                'baseDomain'  => (string) ($this->settings['tenant']['base_domain'] ?? ''),
                'useSubdomains' => (bool) ($this->settings['tenant']['use_subdomains'] ?? false),
                'locale'      => 'es-MX',
            ],
        ];
    }

    /** GET /manifest.webmanifest (PWA Portal Público del Cliente) */
    public function manifest(Request $request, Response $response): Response
    {
        $qp = $request->getQueryParams();
        $scopeParam = strtolower(trim((string) ($qp['app'] ?? $qp['context'] ?? $qp['scope'] ?? 'portal')));

        return $this->buildManifestResponse($request, $response, $scopeParam === 'admin');
    }

    /** GET /admin/manifest.webmanifest (PWA exclusiva del Panel Admin) */
    public function adminManifest(Request $request, Response $response): Response
    {
        return $this->buildManifestResponse($request, $response, true);
    }

    private function buildManifestResponse(Request $request, Response $response, bool $isAdminPwa): Response
    {
        $tenant = $request->getAttribute('tenant');
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
        $prefix = $basePath !== '' ? rtrim($basePath, '/') : '';

        $useSubdomains = (bool) ($this->settings['tenant']['use_subdomains'] ?? false);
        $baseDomain = strtolower(ltrim((string) ($this->settings['tenant']['base_domain'] ?? ''), '.'));
        $reqHost = strtolower($request->getUri()->getHost());
        $onTenantSubdomain = $useSubdomains && $baseDomain !== '' && str_ends_with($reqHost, '.' . $baseDomain);

        // Nombres fijos de plataforma (nunca incluir el nombre del negocio) y scopes completamente aislados
        if ($isAdminPwa) {
            $manifestId = '/mistudio-admin';
            $name = 'MiStudio Admin';
            $shortName = 'MiStudio Admin';
            $description = 'Panel administrativo de MiStudio';
            if (is_array($tenant) && !empty($tenant['slug']) && !$onTenantSubdomain) {
                $slug = (string) $tenant['slug'];
                $startUrl = "{$prefix}/s/{$slug}/admin";
                $scope = "{$prefix}/s/{$slug}/admin";
            } else {
                $startUrl = "{$prefix}/admin";
                $scope = "{$prefix}/admin";
            }
        } else {
            $manifestId = '/mistudio-client';
            $name = 'MiStudio';
            $shortName = 'MiStudio';
            $description = 'Agenda, citas y tienda en línea en MiStudio';
            if (is_array($tenant) && !empty($tenant['slug']) && !$onTenantSubdomain) {
                $slug = (string) $tenant['slug'];
                $startUrl = "{$prefix}/s/{$slug}";
                $scope = $prefix !== '' ? "{$prefix}/" : '/';
            } else {
                $startUrl = $prefix !== '' ? "{$prefix}/" : '/';
                $scope = $prefix !== '' ? "{$prefix}/" : '/';
            }
        }

        $icon192 = "{$prefix}/pwa-icon-192.png";
        $icon512 = "{$prefix}/pwa-icon-512.png";

        // Íconos PNG reales 192x192 y 512x512 con objetos separados para 'any' y 'maskable'
        $icons = [
            ['src' => $icon192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $icon192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => $icon512, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $icon512, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ];

        $origin = $this->requestOrigin($request);
        $manifestPath = $isAdminPwa ? "{$prefix}/admin/manifest.webmanifest" : "{$prefix}/manifest.webmanifest";
        $manifestUrl = rtrim($origin, '/') . $manifestPath;

        $manifest = [
            'id'                          => $manifestId,
            'name'                        => $name,
            'short_name'                  => $shortName,
            'description'                 => $description,
            'start_url'                   => $startUrl,
            'scope'                       => $scope,
            'display'                     => 'standalone',
            'display_override'            => ['standalone', 'minimal-ui'],
            'launch_handler'              => ['client_mode' => ['navigate-existing', 'auto']],
            'orientation'                 => 'portrait',
            'theme_color'                 => '#161616',
            'background_color'            => '#161616',
            'lang'                        => 'es-MX',
            'prefer_related_applications' => false,
            'related_applications'        => [
                ['platform' => 'webapp', 'url' => $manifestUrl],
            ],
            'icons'                       => $icons,
        ];

        $response->getBody()->write((string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/manifest+json; charset=utf-8')
            ->withHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    /**
     * GET /apple-touch-icon.png
     * Sirve siempre un ícono PNG opaco de 180x180 para iOS Safari (sin transparencia).
     */
    public function appleTouchIcon(Request $request, Response $response): Response
    {
        return $this->pwaIcon($request, $response, ['size' => '180']);
    }

    /**
     * GET /pwa-icon-{size:180|192|512}.png y /pwa-icon/{size:180|192|512}.png
     * Genera y cachea un ícono PNG cuadrado opaco (180x180, 192x192 o 512x512) a partir del logo del estudio.
     *
     * @param array<string, string> $args
     */
    public function pwaIcon(Request $request, Response $response, array $args): Response
    {
        $rawSize = (int) ($args['size'] ?? 512);
        $size = in_array($rawSize, [180, 192, 512], true) ? $rawSize : 512;
        $publicRoot = rtrim((string) ($this->settings['paths']['public'] ?? dirname(__DIR__, 2) . '/public'), '/\\');
        $fallback = $size === 180
            ? $publicRoot . '/apple-touch-icon.png'
            : $publicRoot . "/assets/brand/app-icon-{$size}.png";

        $tenant = $request->getAttribute('tenant');
        $logoPath = is_array($tenant) ? $this->resolveTenantRasterLogoPath($tenant) : null;

        $pngBytes = null;
        if ($logoPath !== null && function_exists('imagecreatetruecolor')) {
            $cacheDir = dirname(__DIR__, 2) . '/var/cache/pwa';
            $cacheKey = md5($logoPath . '|' . (string) (@filemtime($logoPath) ?: '') . "|{$size}|opaque_v2");
            $cacheFile = "{$cacheDir}/{$cacheKey}.png";

            if (is_file($cacheFile)) {
                $cached = @file_get_contents($cacheFile);
                if (is_string($cached) && $cached !== '') {
                    $pngBytes = $cached;
                }
            }

            if ($pngBytes === null) {
                $pngBytes = $this->renderSquareLogoPng($logoPath, $size);
                if ($pngBytes !== null) {
                    if (!is_dir($cacheDir)) {
                        @mkdir($cacheDir, 0775, true);
                    }
                    @file_put_contents($cacheFile, $pngBytes);
                }
            }
        }

        if ($pngBytes === null && is_file($fallback)) {
            $pngBytes = @file_get_contents($fallback) ?: '';
        }

        if (($pngBytes === null || $pngBytes === '') && is_file($publicRoot . '/assets/brand/app-icon-192.png') && function_exists('imagecreatetruecolor')) {
            $pngBytes = $this->renderSquareLogoPng($publicRoot . '/assets/brand/app-icon-192.png', $size, [22, 22, 22]);
        }

        $response->getBody()->write((string) $pngBytes);

        return $response
            ->withHeader('Content-Type', 'image/png')
            ->withHeader('Cache-Control', 'public, max-age=86400');
    }

    /** @param array<string, mixed> $tenant */
    private function resolveTenantRasterLogoPath(array $tenant): ?string
    {
        $logoUrl = trim((string) ($tenant['logo_url'] ?? ''));
        if ($logoUrl === '' || str_starts_with($logoUrl, 'http://') || str_starts_with($logoUrl, 'https://')) {
            return null;
        }

        $cleanRel = ltrim(explode('?', $logoUrl, 2)[0], '/');
        $basePath = ltrim(rtrim((string) ($this->settings['app']['base_path'] ?? ''), '/'), '/');
        if ($basePath !== '' && str_starts_with($cleanRel, $basePath . '/')) {
            $cleanRel = substr($cleanRel, strlen($basePath) + 1);
        }
        if (!str_starts_with($cleanRel, 'uploads/')) {
            return null;
        }

        $ext = strtolower(pathinfo($cleanRel, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return null;
        }

        $publicRoot = realpath((string) ($this->settings['paths']['public'] ?? dirname(__DIR__, 2) . '/public'));
        if ($publicRoot === false) {
            return null;
        }

        $full = realpath($publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel));
        if ($full === false || !str_starts_with($full, $publicRoot) || !is_file($full)) {
            return null;
        }

        return $full;
    }

    /** @param array{0:int,1:int,2:int} $bgRgb */
    private function renderSquareLogoPng(string $filePath, int $size, array $bgRgb = [22, 22, 22]): ?string
    {
        $raw = @file_get_contents($filePath);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if (!$src instanceof \GdImage) {
            return null;
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        if ($srcW <= 0 || $srcH <= 0) {
            imagedestroy($src);
            return null;
        }

        $canvas = imagecreatetruecolor($size, $size);
        if (!$canvas instanceof \GdImage) {
            imagedestroy($src);
            return null;
        }

        // Fondo sólido opaco (sin canal alpha final) para compatibilidad estricta con iOS apple-touch-icon y maskable
        $bg = imagecolorallocate($canvas, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
        imagefill($canvas, 0, 0, $bg);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, false);

        $pad = (int) round($size * 0.10);
        $maxInner = $size - ($pad * 2);
        $scale = min($maxInner / $srcW, $maxInner / $srcH);
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));
        $dstX = (int) round(($size - $dstW) / 2);
        $dstY = (int) round(($size - $dstH) / 2);

        imagecopyresampled($canvas, $src, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($src);

        ob_start();
        imagepng($canvas, null, 6);
        $bytes = ob_get_clean();
        imagedestroy($canvas);

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }

    /** @return array<string, mixed> */
    private function shared(Request $request, string $section, string $scope): array
    {
        $tenant = $request->getAttribute('tenant');

        // En desarrollo (?tenant=slug) o en ruta pública /{slug} (o /s/{slug}), propagamos el tenant a la API.
        $path = $request->getUri()->getPath();
        $fromPath = null;
        if (preg_match('#^/s/([a-z0-9][a-z0-9-]*)(?:/|$)#i', $path, $pm)) {
            $fromPath = strtolower($pm[1]);
        } elseif (preg_match('#^/([a-z0-9][a-z0-9-]*)(?:/(?:admin|login))?/?$#i', $path, $pm)) {
            $cand = strtolower($pm[1]);
            if (!in_array($cand, \App\Middlewares\MockTenantMiddleware::RESERVED_ROOT_SEGMENTS, true)) {
                $fromPath = $cand;
            }
        }
        $tenantParam = $fromPath ?? (isset($request->getQueryParams()['tenant']) ? (string) $tenant['slug'] : null);

        $seo = $this->buildTenantSeo($request, $tenant, $scope, "{$section} · {$tenant['name']}");

        return [
            'tenant'      => $tenant,
            'title'       => $seo['title'],
            'seo'         => $seo,
            'basePath'    => $this->settings['app']['base_path'],
            'tenantParam' => $tenantParam,
            'tenantQuery' => $tenantParam !== null ? '?tenant=' . rawurlencode($tenantParam) : '',
            'appConfig'   => [
                'basePath'    => $this->settings['app']['base_path'],
                'appUrl'      => $this->settings['app']['url'],
                'tenantParam' => $tenantParam,
                'tenantSlug'  => (string) $tenant['slug'],
                'scope'       => $scope,
                'currency'    => $this->settings['app']['currency'],
                'locale'      => 'es-MX',
                'role'        => $request->getAttribute('user_role'),
                'permissions' => $request->getAttribute('staff_permissions'),
                'authSource'  => $request->getAttribute('auth_source'),
                'mpIsSandbox' => str_starts_with((string) ($this->settings['mp']['public_key'] ?? ''), 'TEST-')
                    || str_starts_with((string) ($this->settings['mp']['access_token'] ?? ''), 'TEST-')
                    || (trim((string) ($this->settings['mp']['test_payer_email'] ?? '')) !== ''
                        && !str_starts_with(trim((string) ($this->settings['mp']['test_payer_email'] ?? '')), '<')),
                'isDev'          => ($this->settings['app']['env'] ?? 'production') !== 'production',
                'appVersion'     => AppVersion::current()['version'],
                'appCommitCount' => AppVersion::current()['commit_count'],
                'useSubdomains'  => (bool) ($this->settings['tenant']['use_subdomains'] ?? false),
                'baseDomain'     => (string) ($this->settings['tenant']['base_domain'] ?? ''),
            ],
        ];
    }

    /** GET /robots.txt */
    public function robotsTxt(Request $request, Response $response): Response
    {
        if ($request->getAttribute('is_control_host') === true) {
            $body = "User-agent: *\nDisallow: /\n";
        } else {
            $origin = $this->requestOrigin($request);
            $basePath = rtrim((string) ($this->settings['app']['base_path'] ?? ''), '/');
            $sitemapUrl = $origin . $basePath . '/sitemap.xml';
            $body = implode("\n", [
                'User-agent: *',
                'Allow: /',
                'Allow: /assets/',
                'Allow: /favicon.ico',
                'Allow: /favicon-48x48.png',
                'Allow: /favicon-96x96.png',
                'Allow: /favicon-192x192.png',
                'Allow: /apple-touch-icon.png',
                'Allow: /og-mistudio.png',
                'Allow: /sitemap.xml',
                'Disallow: /api/',
                'Disallow: /admin',
                'Disallow: /login',
                'Disallow: /change-password',
                'Disallow: /forgot-password',
                'Disallow: /reset-password',
                'Disallow: /control',
                '',
                'User-agent: Googlebot-Image',
                'Allow: /',
                'Allow: /assets/',
                'Allow: /favicon.ico',
                'Allow: /favicon-48x48.png',
                'Allow: /favicon-96x96.png',
                'Allow: /favicon-192x192.png',
                'Allow: /apple-touch-icon.png',
                'Allow: /og-mistudio.png',
                '',
                'Sitemap: ' . $sitemapUrl,
                '',
            ]);
        }

        $response->getBody()->write($body);

        return $response
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=3600');
    }

    /** GET /sitemap.xml */
    public function sitemapXml(Request $request, Response $response): Response
    {
        $urls = [];
        $today = date('Y-m-d');

        if ($request->getAttribute('is_control_host') !== true) {
            $origin = $this->requestOrigin($request);
            $basePath = rtrim((string) ($this->settings['app']['base_path'] ?? ''), '/');
            $tenant = $request->getAttribute('tenant');

            if (is_array($tenant)) {
                $slug = strtolower(trim((string) ($tenant['slug'] ?? '')));
                $sub = TenantSubscription::evaluate($tenant);
                if ($sub['allowed'] && !$this->isNoindexSlug($slug)) {
                    $urls[] = [
                        'loc'        => $origin . $basePath . '/',
                        'lastmod'    => $this->isoDate($tenant['updated_at'] ?? null) ?? $today,
                        'changefreq' => 'daily',
                        'priority'   => '1.0',
                    ];
                }
            } else {
                // Dominio principal (https://mistudio.style/): portada + estudios públicos activos
                $urls[] = [
                    'loc'        => $origin . $basePath . '/',
                    'lastmod'    => $today,
                    'changefreq' => 'weekly',
                    'priority'   => '1.0',
                ];

                if ($this->tenants !== null) {
                    $useSubdomains = (bool) ($this->settings['tenant']['use_subdomains'] ?? false);
                    $baseDomain = strtolower(ltrim((string) ($this->settings['tenant']['base_domain'] ?? ''), '.'));

                    foreach ($this->tenants->listPublicForSitemap() as $row) {
                        $slug = strtolower(trim((string) ($row['slug'] ?? '')));
                        if ($slug === '' || $this->isNoindexSlug($slug)) {
                            continue;
                        }
                        $loc = ($useSubdomains && $baseDomain !== '')
                            ? 'https://' . $slug . '.' . $baseDomain . '/'
                            : $origin . $basePath . '/' . rawurlencode($slug) . '/';
                        $urls[] = [
                            'loc'        => $loc,
                            'lastmod'    => $this->isoDate($row['updated_at']) ?? $today,
                            'changefreq' => 'daily',
                            'priority'   => '0.8',
                        ];
                    }
                }
            }
        }

        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($urls as $u) {
            $lines[] = '  <url>';
            $lines[] = '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
            $lines[] = '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>';
            $lines[] = '    <changefreq>' . $u['changefreq'] . '</changefreq>';
            $lines[] = '    <priority>' . $u['priority'] . '</priority>';
            $lines[] = '  </url>';
        }
        $lines[] = '</urlset>';

        $response->getBody()->write(implode("\n", $lines) . "\n");

        return $response
            ->withHeader('Content-Type', 'application/xml; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=3600');
    }

    /** @return array<string, mixed> */
    private function buildOnboardingSeo(Request $request): array
    {
        $origin = $this->requestOrigin($request);
        $basePath = rtrim((string) ($this->settings['app']['base_path'] ?? ''), '/');
        $canonical = $origin . $basePath . '/';
        $ogImage = $this->brandOgImage($request);
        $title = 'MiStudio · Agenda online, cobros y app para belleza, estética y arte corporal';
        $description = 'Plataforma todo en uno para estéticas, barberías, estudios de uñas, pestañas y cejas, spas y estudios de arte corporal (tatuajes, piercing y micropigmentación). Citas 24/7, cobros con Mercado Pago, tienda en línea y tu propia app instalable.';

        $favicon192 = $origin . $basePath . '/favicon-192x192.png';
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type'         => 'WebSite',
                    '@id'           => $canonical . '#website',
                    'url'           => $canonical,
                    'name'          => 'MiStudio',
                    'alternateName' => ['MiStudio Style', 'MiStudio Belleza y Estética'],
                    'description'   => 'Plataforma todo en uno de agenda online, cobros con Mercado Pago, tienda y app instalable para negocios de belleza, estética y arte corporal (tatuajes, piercing y micropigmentación).',
                    'inLanguage'    => 'es-MX',
                    'publisher'     => [
                        '@id' => $canonical . '#organization',
                    ],
                ],
                [
                    '@type'   => 'Organization',
                    '@id'     => $canonical . '#organization',
                    'name'    => 'MiStudio',
                    'url'     => $canonical,
                    'logo'    => [
                        '@type'  => 'ImageObject',
                        'url'    => $favicon192,
                        'width'  => 192,
                        'height' => 192,
                    ],
                    'founder' => [
                        '@type' => 'Organization',
                        'name'  => 'Nagual Tech Studio',
                    ],
                    'sameAs'  => [
                        'https://www.instagram.com/mistudio.style/',
                    ],
                ],
                [
                    '@type'               => 'SoftwareApplication',
                    '@id'                 => $canonical . '#software',
                    'name'                => 'MiStudio',
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem'     => 'Web, iOS, Android (PWA)',
                    'description'         => 'Sistema de reservas 24/7, gestión de especialistas, cobros en línea con Mercado Pago, tienda de productos y aplicación web progresiva instalable para estéticas, barberías, estudios de uñas, pestañas y cejas, spas y estudios de arte corporal (tatuajes, piercing y micropigmentación).',
                    'offers'              => [
                        '@type'         => 'AggregateOffer',
                        'priceCurrency' => 'MXN',
                        'lowPrice'      => '274',
                        'highPrice'     => '349',
                        'offerCount'    => '3',
                    ],
                ],
                [
                    '@type'      => 'FAQPage',
                    '@id'        => $canonical . '#faq',
                    'mainEntity' => [
                        [
                            '@type'          => 'Question',
                            'name'           => '¿Qué es MiStudio y para qué tipo de negocios funciona?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => 'MiStudio es una plataforma todo en uno diseñada para negocios de belleza, estética y arte corporal: estéticas, barberías, estudios de uñas, pestañas y cejas, spas y estudios de arte corporal (tatuajes, piercing y micropigmentación).',
                            ],
                        ],
                        [
                            '@type'          => 'Question',
                            'name'           => '¿Cómo funcionan los cobros y anticipos en MiStudio?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => 'MiStudio se integra directamente con Mercado Pago para que puedas cobrar anticipos o servicios completos en línea al momento de agendar, reduciendo cancelaciones de último minuto y plantones.',
                            ],
                        ],
                        [
                            '@type'          => 'Question',
                            'name'           => '¿Mis clientes tienen que descargar una app pesada de la tienda?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => 'No. Cada negocio obtiene su propio enlace personalizado (tunegocio.mistudio.style) que funciona como una aplicación web instalable (PWA) directamente en iPhone y Android con el ícono de tu marca.',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return [
            'title'               => $title,
            'description'         => $description,
            'keywords'            => 'agenda online belleza, sistema de citas estética, software para salones de belleza, agenda para lashistas, agenda para uñas, citas 24/7 mercado pago, app para barberías, gestión de spa, agenda para estudios de tatuajes, citas piercing y micropigmentación, software arte corporal, MiStudio, MiStudio Style',
            'author'              => 'Nagual Tech Studio',
            'publisher'           => 'MiStudio',
            'application_name'    => 'MiStudio',
            'theme_color'         => '#161616',
            'robots'              => 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1',
            'googlebot'           => 'index, follow',
            'canonical'           => $canonical,
            'hreflangs'           => [
                'es-MX' => $canonical,
                'es'    => $canonical,
            ],
            'og_type'             => 'website',
            'site_name'           => 'MiStudio',
            'og_title'            => 'MiStudio',
            'og_description'      => 'Automatiza tu agenda 24/7, cobra anticipos con Mercado Pago, vende productos en línea y ofrece tu propia app instalable. Todo desde un solo lugar.',
            'image'               => $ogImage,
            'image_width'         => 1200,
            'image_height'        => 630,
            'image_alt'           => 'MiStudio - Plataforma de citas y gestión para belleza, estética y arte corporal',
            'twitter_site'        => '@mistudio.style',
            'twitter_title'       => 'MiStudio',
            'twitter_description' => 'Citas 24/7, cobros con Mercado Pago, tienda online y tu propia app instalable para estéticas, barberías, estudios de uñas, pestañas y cejas, spas y estudios de arte corporal (tatuajes, piercing y micropigmentación).',
            'twitter_image_alt'   => 'MiStudio - Infraestructura digital para belleza, estética y arte corporal',
            'favicon'             => null,
            'json_ld'             => $jsonLd,
        ];
    }

    /**
     * @param array<string, mixed> $tenant
     * @return array<string, mixed>
     */
    private function buildTenantSeo(Request $request, array $tenant, string $scope, string $fallbackTitle): array
    {
        $origin = $this->requestOrigin($request);
        $basePath = rtrim((string) ($this->settings['app']['base_path'] ?? ''), '/');
        $name = trim((string) ($tenant['name'] ?? 'MiStudio'));
        $slug = trim((string) ($tenant['slug'] ?? ''));
        $isPublicPortal = $scope === 'portal';

        $useSubdomains = (bool) ($this->settings['tenant']['use_subdomains'] ?? false);
        $baseDomain = strtolower(ltrim((string) ($this->settings['tenant']['base_domain'] ?? ''), '.'));
        $canonical = null;
        if ($isPublicPortal && $slug !== '') {
            $canonical = ($useSubdomains && $baseDomain !== '')
                ? 'https://' . $slug . '.' . $baseDomain . '/'
                : $origin . $basePath . '/' . rawurlencode($slug) . '/';
        }

        // Imagen para compartir (WhatsApp / Facebook / X): logo del suscriptor en PNG 512x512 si subió uno, o tarjeta OG de MiStudio
        $ogImage = $this->brandOgImage($request);
        $ogW = 1200;
        $ogH = 630;
        $favicon = null;

        $logoUrl = trim((string) ($tenant['logo_url'] ?? ''));
        if ($logoUrl !== '') {
            if (str_starts_with($logoUrl, 'https://') || str_starts_with($logoUrl, 'http://')) {
                $ogImage = $logoUrl;
                $ogW = 512;
                $ogH = 512;
                $favicon = $logoUrl;
            } elseif ($slug !== '') {
                $ver = substr(md5($logoUrl . '|' . (string) ($tenant['updated_at'] ?? '')), 0, 8);
                $iconPath = $basePath . '/pwa-icon/512.png?tenant=' . rawurlencode($slug) . '&v=' . $ver;
                $ogImage = $origin . $iconPath;
                $ogW = 512;
                $ogH = 512;
                $favicon = $iconPath;
            }
        }

        $tagline = trim((string) ($tenant['tagline'] ?? ''));
        $title = $isPublicPortal ? "{$name} · Reserva tu cita en línea" : $fallbackTitle;
        $description = $isPublicPortal
            ? ($tagline !== ''
                ? "{$tagline} · Agenda tu cita en línea 24/7 en {$name} a través de MiStudio."
                : "Agenda tu cita en línea 24/7 en {$name}. Consulta servicios, horarios disponibles y productos desde tu celular.")
            : "Panel de administración de {$name} en MiStudio.";

        $jsonLd = null;
        if ($isPublicPortal && $canonical !== null) {
            $sameAs = array_values(array_filter([
                self::safeExternalUrl((string) ($tenant['instagram_url'] ?? '')),
                self::safeExternalUrl((string) ($tenant['facebook_url'] ?? '')),
                self::safeExternalUrl((string) ($tenant['tiktok_url'] ?? '')),
            ]));
            $business = [
                '@context'        => 'https://schema.org',
                '@type'           => 'HealthAndBeautyBusiness',
                'name'            => $name,
                'url'             => $canonical,
                'image'           => $ogImage,
                'logo'            => $ogImage,
                'description'     => $description,
                'potentialAction' => [
                    '@type'  => 'ReserveAction',
                    'target' => [
                        '@type'          => 'EntryPoint',
                        'urlTemplate'    => $canonical,
                        'actionPlatform' => [
                            'https://schema.org/DesktopWebPlatform',
                            'https://schema.org/MobileWebPlatform',
                        ],
                    ],
                ],
            ];
            $phone = trim((string) ($tenant['whatsapp_number'] ?? ''));
            if ($phone !== '') {
                $business['telephone'] = '+' . ltrim($phone, '+');
            }
            $address = trim((string) ($tenant['address'] ?? ''));
            if ($address !== '') {
                $business['address'] = [
                    '@type'         => 'PostalAddress',
                    'streetAddress' => $address,
                ];
            }
            if ($sameAs !== []) {
                $business['sameAs'] = $sameAs;
            }
            $jsonLd = $business;
        }

        $isTestSlug = $this->isNoindexSlug($slug);
        $indexable = $isPublicPortal && !$isTestSlug;

        return [
            'title'        => $title,
            'description'  => $description,
            'keywords'     => $indexable ? "{$name}, citas en línea, reservar cita, agenda online, MiStudio" : null,
            'robots'       => $indexable ? 'index, follow, max-image-preview:large, max-snippet:-1' : 'noindex, nofollow',
            'googlebot'    => $indexable ? 'index, follow' : 'noindex, nofollow',
            'canonical'    => $indexable ? $canonical : null,
            'og_type'      => 'website',
            'site_name'    => $isPublicPortal ? $name : 'MiStudio',
            'image'        => $ogImage,
            'image_width'  => $ogW,
            'image_height' => $ogH,
            'image_alt'    => $name,
            'favicon'      => $favicon,
            'json_ld'      => $indexable ? $jsonLd : null,
        ];
    }

    private function isNoindexSlug(string $slug): bool
    {
        $clean = strtolower(trim($slug));
        if ($clean === '') {
            return false;
        }

        $configured = array_filter(array_map(
            static fn (string $s): string => strtolower(trim($s)),
            explode(',', (string) ($_ENV['SEO_NOINDEX_SLUGS'] ?? '')),
        ));
        $blocked = array_unique(array_merge(self::DEFAULT_NOINDEX_SLUGS, $configured));

        if (in_array($clean, $blocked, true)) {
            return true;
        }

        return preg_match('/^(barber|demo|prueba|test)(-[a-z0-9]+)?$/i', $clean) === 1;
    }

    private function brandOgImage(Request $request): string
    {
        $origin = $this->requestOrigin($request);
        $basePath = rtrim((string) ($this->settings['app']['base_path'] ?? ''), '/');

        return $origin . $basePath . '/og-mistudio.png';
    }

    private function requestOrigin(Request $request): string
    {
        $proto = strtolower(trim($request->getHeaderLine('X-Forwarded-Proto')));
        if ($proto !== 'http' && $proto !== 'https') {
            $proto = strtolower($request->getUri()->getScheme()) ?: 'https';
        }
        $host = trim($request->getHeaderLine('X-Forwarded-Host'));
        if ($host === '') {
            $host = trim($request->getUri()->getHost());
            $port = $request->getUri()->getPort();
            if ($port !== null && !in_array($port, [80, 443], true)) {
                $host .= ':' . $port;
            }
        }
        if ($host === '') {
            return rtrim((string) ($this->settings['app']['url'] ?? 'https://mistudio.style'), '/');
        }

        return $proto . '://' . $host;
    }

    private function isoDate(?string $ts): ?string
    {
        if ($ts === null || trim($ts) === '') {
            return null;
        }
        $parsed = strtotime($ts);

        return $parsed !== false ? date('Y-m-d', $parsed) : null;
    }

    private static function safeExternalUrl(string $url): ?string
    {
        $clean = trim($url);
        if ($clean === '' || (!str_starts_with($clean, 'https://') && !str_starts_with($clean, 'http://'))) {
            return null;
        }

        return $clean;
    }
}
