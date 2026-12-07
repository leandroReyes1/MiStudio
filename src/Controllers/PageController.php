<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\AppVersion;
use App\Support\View;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Sirve las dos SPA ligeras (Alpine.js) que consumen la API. */
final class PageController extends Controller
{
    /** @param array<string, mixed> $settings */
    public function __construct(
        private readonly View $view,
        private readonly array $settings,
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

        return $this->view->render($response, 'onboarding/index', [
            'title'       => 'Crea tu estudio · MiStudio',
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

        $subStatus = (string) ($tenant['subscription_status'] ?? 'active');
        if (in_array($subStatus, ['suspended', 'cancelled'], true)) {
            return $this->renderSuspendedStudio($response, $tenant);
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
    private function renderSuspendedStudio(Response $response, array $tenant): Response
    {
        $studioName = htmlspecialchars((string) ($tenant['name'] ?? 'Este estudio'), ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$studioName} · Temporalmente inactivo</title>
  <style>
    body{margin:0;min-height:100vh;display:grid;place-items:center;background:#111113;color:#F5F5F7;font-family:system-ui,-apple-system,sans-serif;padding:24px;}
    .card{max-width:440px;width:100%;background:#18181B;border:1px solid rgba(255,255,255,.1);border-radius:24px;padding:32px;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.45);}
    .badge{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:rgba(197,168,128,.12);border:1px solid rgba(197,168,128,.3);color:#E2CBA6;font-size:12px;font-weight:600;margin-bottom:16px;}
    h1{margin:0 0 10px;font-size:22px;line-height:1.25;}
    p{margin:0;color:#A1A1AA;font-size:14px;line-height:1.6;}
    a{display:inline-block;margin-top:22px;padding:10px 18px;border-radius:999px;background:#C5A880;color:#111113;font-weight:600;font-size:13px;text-decoration:none;}
  </style>
</head>
<body>
  <main class="card">
    <span class="badge">MiStudio</span>
    <h1>{$studioName} no está disponible en este momento</h1>
    <p>La suscripción de este estudio se encuentra temporalmente inactiva. Si eres el propietario, contacta a soporte para reactivar tu servicio.</p>
    <a href="https://mistudio.style">Ir a MiStudio</a>
  </main>
</body>
</html>
HTML;
        $response->getBody()->write($html);

        return $response->withStatus(402)->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /** GET /admin y /s/{slug}/admin */
    public function admin(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/index', $this->shared($request, 'Panel', 'admin'));
    }

    /** GET /login y /s/{slug}/login */
    public function login(Request $request, Response $response): Response
    {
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

        return [
            'title'       => $title,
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

    /** GET /manifest.webmanifest */
    public function manifest(Request $request, Response $response): Response
    {
        $tenant = $request->getAttribute('tenant');
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
        $prefix = $basePath !== '' ? rtrim($basePath, '/') : '';
        $scopeParam = strtolower(trim((string) ($request->getQueryParams()['scope'] ?? 'portal')));
        $isAdminPwa = $scopeParam === 'admin';

        $useSubdomains = (bool) ($this->settings['tenant']['use_subdomains'] ?? false);
        $baseDomain = strtolower(ltrim((string) ($this->settings['tenant']['base_domain'] ?? ''), '.'));
        $reqHost = strtolower($request->getUri()->getHost());
        $onTenantSubdomain = $useSubdomains && $baseDomain !== '' && str_ends_with($reqHost, '.' . $baseDomain);

        if (is_array($tenant) && !empty($tenant['slug'])) {
            $slug = (string) $tenant['slug'];
            if ($onTenantSubdomain) {
                $startUrl = $isAdminPwa ? "{$prefix}/admin" : ($prefix !== '' ? "{$prefix}/" : '/');
            } else {
                $startUrl = $isAdminPwa ? "{$prefix}/{$slug}/admin" : "{$prefix}/{$slug}";
            }
            $scope = $startUrl;
            $rawName = (string) $tenant['name'];
            $description = $isAdminPwa
                ? "Panel administrativo de {$rawName} en MiStudio"
                : (string) ($tenant['tagline'] ?? 'Agenda y administra tus citas en línea');
        } else {
            $startUrl = $prefix . '/';
            $scope = $prefix . '/';
            $description = 'Agenda, citas y tienda en línea para estudios y salones';
        }

        // Las 2 apps instalables siempre llevan el logo oficial de MiStudio, nombre propio
        // (MiStudio para cliente / MiStudio Admin para panel) y scope/id independientes
        // para que Chrome/Edge/Samsung Internet permitan instalar ambas en el mismo celular.
        $name = $isAdminPwa ? 'MiStudio Admin' : 'MiStudio';
        $shortName = $isAdminPwa ? 'MiStudio Admin' : 'MiStudio';
        $baseAssets = $prefix . '/assets';
        $icon192 = "{$baseAssets}/brand/app-icon-192.png";
        $icon512 = "{$baseAssets}/brand/app-icon-512.png";

        // Íconos PNG con dimensiones reales exactas (192x192 y 512x512) requeridos por Chrome/Edge/Android para instalar PWA.
        $icons = [
            ['src' => $icon192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $icon192, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => $icon512, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $icon512, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ];

        $manifest = [
            'id'                          => $startUrl,
            'name'                        => $name,
            'short_name'                  => $shortName,
            'description'                 => $description,
            'start_url'                   => $startUrl,
            'scope'                       => $scope,
            'display'                     => 'standalone',
            'orientation'                 => 'portrait-primary',
            'theme_color'                 => '#1E1E1E',
            'background_color'            => '#FAF8F5',
            'lang'                        => 'es-MX',
            'prefer_related_applications' => false,
            'icons'                       => $icons,
        ];

        $response->getBody()->write((string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/manifest+json; charset=utf-8')
            ->withHeader('Cache-Control', 'no-cache');
    }

    /**
     * GET /pwa-icon/{size:192|512}.png?tenant={slug}
     * Genera y cachea un ícono PNG cuadrado exacto (192x192 o 512x512) a partir del logo del estudio.
     *
     * @param array<string, string> $args
     */
    public function pwaIcon(Request $request, Response $response, array $args): Response
    {
        $size = ((int) ($args['size'] ?? 512)) === 192 ? 192 : 512;
        $publicRoot = rtrim((string) ($this->settings['paths']['public'] ?? dirname(__DIR__, 2) . '/public'), '/\\');
        $fallback = $publicRoot . "/assets/brand/app-icon-{$size}.png";

        $tenant = $request->getAttribute('tenant');
        $logoPath = is_array($tenant) ? $this->resolveTenantRasterLogoPath($tenant) : null;

        $pngBytes = null;
        if ($logoPath !== null && function_exists('imagecreatetruecolor')) {
            $cacheDir = dirname(__DIR__, 2) . '/var/cache/pwa';
            $cacheKey = md5($logoPath . '|' . (string) (@filemtime($logoPath) ?: '') . "|{$size}");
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

    private function renderSquareLogoPng(string $filePath, int $size): ?string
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

        // Fondo limpio (#FFFFFF) + ajuste centrado con margen seguro del 10% (compatible con íconos maskable en Android/iOS)
        $bg = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $bg);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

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

        return [
            'tenant'      => $tenant,
            'title'       => "{$section} · {$tenant['name']}",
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
}
