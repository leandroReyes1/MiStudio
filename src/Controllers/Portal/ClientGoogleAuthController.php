<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Exceptions\ValidationException;
use App\Services\ClientAuthService;
use App\Services\ClientGoogleAuthService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Canal aislado de autenticación con Google OAuth 2.0 centralizado para clientes finales (*.mistudio.style).
 *
 * Rutas:
 *  - GET  /api/client-auth/google/start    (en mistudio.style)       -> valida tenant, firma state y redirige a Google
 *  - GET  /api/client-auth/google/callback (en mistudio.style)       -> intercambia code, valida id_token RS256 y redirige con handoff (60 s)
 *  - GET  /api/client-auth/google/finish   (en {tenant}.mistudio.style) -> consume handoff de un solo uso, emite cookie `mistudio_client_session` y redirige a return_to
 *  - POST /api/client-auth/google          (retrocompatibilidad)     -> valida ID Token directo y emite `mistudio_client_session`
 *  - GET  /api/client-auth/me              -> devuelve cliente actual o modo invitado (siempre HTTP 200)
 *  - POST /api/client-auth/phone           -> guarda WhatsApp (10 dígitos) protegido por ClientAuthMiddleware
 *  - POST /api/client-auth/logout          -> limpia ÚNICAMENTE las cookies del canal de clientes
 */
final class ClientGoogleAuthController extends Controller
{
    private const LEGACY_CLIENT_COOKIE = 'citas_client_token';

    public function __construct(
        private readonly ClientGoogleAuthService $googleAuth,
        private readonly ClientAuthService $legacyClientAuth,
    ) {
    }

    /** GET /api/client-auth/google/start?tenant={slug}&return_to={ruta} (en dominio raíz mistudio.style) */
    public function start(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $tenantSlug = trim((string) ($query['tenant'] ?? ''));
        $returnTo = (string) ($query['return_to'] ?? '/');

        $authorizeUrl = $this->googleAuth->buildGoogleAuthorizeUrl($tenantSlug, $returnTo);

        return $response
            ->withStatus(302)
            ->withHeader('Location', $authorizeUrl)
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
    }

    /** GET /api/client-auth/google/callback?code=...&state=... (en dominio raíz mistudio.style) */
    public function callback(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $state = trim((string) ($query['state'] ?? ''));
        $code = trim((string) ($query['code'] ?? ''));
        $oauthError = trim((string) ($query['error'] ?? ''));

        // Si el usuario canceló en Google o Google devolvió error, regresar al estudio sin pantalla rota
        if ($oauthError !== '' || $code === '') {
            $fallback = $this->safeErrorRedirectFromState($state, $oauthError !== '' ? $oauthError : 'cancelled');

            return $response
                ->withStatus(302)
                ->withHeader('Location', $fallback)
                ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        }

        try {
            $result = $this->googleAuth->handleGoogleCallback($code, $state);

            return $response
                ->withStatus(302)
                ->withHeader('Location', $result['finish_url'])
                ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        } catch (\Throwable $e) {
            error_log(sprintf('[ClientGoogleAuth callback error] %s: %s', $e::class, $e->getMessage()));
            $fallback = $this->safeErrorRedirectFromState($state, 'oauth_failed');

            return $response
                ->withStatus(302)
                ->withHeader('Location', $fallback)
                ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        }
    }

    /** GET /api/client-auth/google/finish?token={handoff_token}&return_to={ruta} (en {tenant}.mistudio.style) */
    public function finish(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $tenant = $request->getAttribute('tenant');
        $tenantSlug = is_array($tenant) ? (string) ($tenant['slug'] ?? '') : '';

        $query = $request->getQueryParams();
        $handoffToken = trim((string) ($query['token'] ?? ''));
        $returnTo = $this->googleAuth->sanitizeReturnTo((string) ($query['return_to'] ?? '/'));

        try {
            $result = $this->googleAuth->consumeHandoffToken($tenantId, $tenantSlug, $handoffToken);
        } catch (\Throwable $e) {
            error_log(sprintf('[ClientGoogleAuth finish error] %s: %s', $e::class, $e->getMessage()));
            $errorUrl = $this->googleAuth->appendQueryToRelativeUrl($returnTo, ['google_auth_error' => 'expired']);

            return $response
                ->withStatus(302)
                ->withHeader('Location', $errorUrl)
                ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        }

        $targetUrl = !empty($result['needs_phone'])
            ? $this->googleAuth->appendQueryToRelativeUrl($returnTo, ['ask_phone' => '1'])
            : $returnTo;

        $redirect = $response
            ->withStatus(302)
            ->withHeader('Location', $targetUrl)
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');

        return $this->withClientSessionCookie($redirect, $result['token'], $request);
    }

    /** POST /api/client-auth/google (retrocompatibilidad para token directo) */
    public function google(Request $request, Response $response): Response
    {
        $input = $this->input($request);
        $credential = trim((string) ($input['credential'] ?? ''));
        if ($credential === '') {
            throw new ValidationException(['credential' => 'Falta el token de Google.']);
        }

        $result = $this->googleAuth->authenticateWithGoogle($this->tenantId($request), $credential);

        $json = $this->json($response, [
            'ok'                  => true,
            'authenticated'       => true,
            'client'              => $result['client'],
            'needs_phone'         => $result['needs_phone'],
            'retouch_service_ids' => $result['retouch_service_ids'],
        ]);

        return $this->withClientSessionCookie($json, $result['token'], $request);
    }

    /** GET /api/client-auth/me */
    public function me(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $cookies = $request->getCookieParams();

        $client = null;
        $sessionToken = is_string($cookies[ClientGoogleAuthService::COOKIE_NAME] ?? null)
            ? trim($cookies[ClientGoogleAuthService::COOKIE_NAME])
            : '';

        if ($sessionToken !== '') {
            $client = $this->googleAuth->resolveClientFromToken($tenantId, $sessionToken);
        }

        // Compatibilidad con clientes que iniciaron sesión previamente con correo/contraseña
        if ($client === null) {
            $legacyToken = is_string($cookies[self::LEGACY_CLIENT_COOKIE] ?? null)
                ? trim($cookies[self::LEGACY_CLIENT_COOKIE])
                : '';
            if ($legacyToken !== '') {
                $client = $this->legacyClientAuth->fromToken($tenantId, $legacyToken);
            }
        }

        if ($client === null) {
            return $this->json($response, [
                'ok'                  => true,
                'authenticated'       => false,
                'client'              => null,
                'needs_phone'         => false,
                'retouch_service_ids' => [],
            ]);
        }

        $retouchIds = $this->googleAuth->retouchServiceIds($tenantId, (int) $client['id']);

        return $this->json($response, [
            'ok'                  => true,
            'authenticated'       => true,
            'client'              => $client,
            'needs_phone'         => trim((string) ($client['phone'] ?? '')) === '',
            'retouch_service_ids' => $retouchIds,
        ]);
    }

    /** POST /api/client-auth/phone (protegido por ClientAuthMiddleware) */
    public function savePhone(Request $request, Response $response): Response
    {
        $client = $request->getAttribute('client_auth_user');
        if (!is_array($client)) {
            throw new ValidationException(['phone' => 'Sesión de cliente no válida.']);
        }

        $input = $this->input($request);
        $phone = (string) ($input['phone'] ?? '');
        $result = $this->googleAuth->savePhone($this->tenantId($request), $client, $phone);

        return $this->json($response, [
            'ok'                  => true,
            'client'              => $result['client'],
            'needs_phone'         => $result['needs_phone'],
            'retouch_service_ids' => $result['retouch_service_ids'],
        ]);
    }

    /** POST /api/client-auth/logout */
    public function logout(Request $request, Response $response): Response
    {
        $json = $this->json($response, ['ok' => true]);
        $json = $this->clearCookie($json, ClientGoogleAuthService::COOKIE_NAME, $request);
        $json = $this->clearCookie($json, self::LEGACY_CLIENT_COOKIE, $request);

        return $json;
    }

    private function safeErrorRedirectFromState(string $state, string $errorCode): string
    {
        try {
            $stateData = $this->googleAuth->verifyOAuthState($state);

            return $this->googleAuth->buildTenantReturnUrl(
                $stateData['tenant'],
                $stateData['return_to'],
                ['google_auth_error' => $errorCode],
            );
        } catch (\Throwable) {
            return '/?google_auth_error=' . rawurlencode($errorCode);
        }
    }

    private function withClientSessionCookie(Response $response, string $token, Request $request): Response
    {
        $secure = $this->isHttps($request) ? '; Secure' : '';
        $domain = $this->cookieDomainAttr($request);
        $cookie = sprintf(
            '%s=%s; Path=/; Max-Age=%d%s; HttpOnly; SameSite=Lax%s',
            ClientGoogleAuthService::COOKIE_NAME,
            rawurlencode($token),
            $this->googleAuth->ttlSeconds(),
            $domain,
            $secure,
        );

        return $response->withAddedHeader('Set-Cookie', $cookie);
    }

    private function clearCookie(Response $response, string $cookieName, Request $request): Response
    {
        $secure = $this->isHttps($request) ? '; Secure' : '';
        $expired = 'Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT';

        $response = $response->withAddedHeader(
            'Set-Cookie',
            sprintf('%s=; Path=/; %s; HttpOnly; SameSite=Lax%s', $cookieName, $expired, $secure),
        );

        $domain = $this->cookieDomainAttr($request);
        if ($domain !== '') {
            $response = $response->withAddedHeader(
                'Set-Cookie',
                sprintf('%s=; Path=/; %s%s; HttpOnly; SameSite=Lax%s', $cookieName, $expired, $domain, $secure),
            );
        }

        return $response;
    }

    private function isHttps(Request $request): bool
    {
        return $request->getUri()->getScheme() === 'https'
            || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https';
    }

    /** Comparte la cookie entre subdominios de estudios cuando el host pertenece a TENANT_BASE_DOMAIN. */
    private function cookieDomainAttr(Request $request): string
    {
        $base = strtolower(ltrim((string) ($_ENV['TENANT_BASE_DOMAIN'] ?? ''), '.'));
        $host = strtolower($request->getUri()->getHost());
        if ($base !== '' && str_contains($base, '.') && ($host === $base || str_ends_with($host, '.' . $base))) {
            return '; Domain=.' . $base;
        }

        return '';
    }
}
