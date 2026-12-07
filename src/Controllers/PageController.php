<?php

declare(strict_types=1);

namespace App\Controllers;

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

    /** GET /registro y /suscripcion (Onboarding B2B de MiStudio) */
    public function onboarding(Request $request, Response $response): Response
    {
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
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
            ],
        ]);
    }

    /** GET / y /s/{slug} */
    public function portal(Request $request, Response $response): Response
    {
        if ($request->getAttribute('tenant') === null) {
            return $this->onboarding($request, $response);
        }

        return $this->view->render($response, 'portal/index', $this->shared($request, 'Reserva tu cita', 'portal'));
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
                'locale'      => 'es-MX',
            ],
        ];
    }

    /** GET /manifest.webmanifest */
    public function manifest(Request $request, Response $response): Response
    {
        $tenant = $request->getAttribute('tenant');
        $basePath = (string) ($this->settings['app']['base_path'] ?? '');
        $tenantParam = isset($request->getQueryParams()['tenant']) ? (string) $tenant['slug'] : null;
        $query = $tenantParam !== null ? '?tenant=' . rawurlencode($tenantParam) : '';
        $startUrl = ($basePath !== '' ? $basePath : '') . '/' . $query;
        $scope = ($basePath !== '' ? $basePath : '') . '/';

        $baseAssets = ($basePath !== '' ? $basePath : '') . '/assets';
        // Íconos PNG con dimensiones reales exactas (192x192 y 512x512) requeridos por Chrome/Edge/Android para instalar PWA.
        $icons = [
            ['src' => "{$baseAssets}/brand/app-icon-192.png", 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => "{$baseAssets}/brand/app-icon-192.png", 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => "{$baseAssets}/brand/app-icon-512.png", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => "{$baseAssets}/brand/app-icon-512.png", 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ];

        $name = (string) $tenant['name'];
        $shortName = mb_strlen($name) > 16 ? mb_substr($name, 0, 16) : $name;

        $manifest = [
            'id'                          => $startUrl,
            'name'                        => $name,
            'short_name'                  => $shortName,
            'description'                 => (string) ($tenant['tagline'] ?? 'Agenda y administra tus citas en línea'),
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
                'isDev'       => ($this->settings['app']['env'] ?? 'production') !== 'production',
            ],
        ];
    }
}
