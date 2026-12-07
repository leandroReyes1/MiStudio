<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Services\IdAuthClient;
use DateTimeImmutable;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware exclusivo para el panel privado MiStudio Control (https://control.mistudio.style).
 *
 * Reglas de seguridad:
 *  - Verifica sesión activa en ID · Access & Identity (cookie HttpOnly `session` o Bearer).
 *  - Si el access token venció, intenta renovarlo con `session_refresh` rotando ambas cookies.
 *  - Exige que el correo verificado por ID esté en la lista blanca `SUPERADMIN_EMAILS` (.env).
 *  - En producción falla cerrado (403) si `SUPERADMIN_EMAILS` está vacío.
 */
final class SuperAdminAuthMiddleware implements MiddlewareInterface
{
    /** @param list<string> $allowedEmails */
    public function __construct(
        private readonly IdAuthClient $idAuth,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly array $allowedEmails,
        private readonly string $baseDomain,
        private readonly bool $isProd,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->idAuth->isConfigured()) {
            if ($this->isProd) {
                return $this->jsonError(503, 'El servicio de autenticación ID no está configurado.', 'AUTH_NOT_CONFIGURED');
            }

            $request = $request->withAttribute('superadmin_user', [
                'id'    => 'dev-superadmin',
                'name'  => 'SuperAdmin Local',
                'email' => $this->allowedEmails[0] ?? 'dev@mistudio.local',
                'role'  => 'superadmin',
            ]);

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
            return $this->applyCookies(
                $this->jsonError(401, 'Inicia sesión con tu cuenta de ID para continuar.', 'UNAUTHORIZED'),
                $cookiesToSet,
            );
        }

        $user = $result['data']['user'];
        $email = strtolower(trim((string) ($user['email'] ?? '')));

        if ($this->allowedEmails === []) {
            return $this->applyCookies(
                $this->jsonError(
                    403,
                    'SUPERADMIN_EMAILS no está configurado en el servidor. Agrega tu correo autorizado en .env.',
                    'SUPERADMIN_NOT_CONFIGURED',
                ),
                $cookiesToSet,
            );
        }

        if ($email === '' || !in_array($email, $this->allowedEmails, true)) {
            return $this->applyCookies(
                $this->jsonError(
                    403,
                    'Tu cuenta (' . ($email !== '' ? $email : 'sin correo') . ') no tiene permisos para acceder a MiStudio Control.',
                    'SUPERADMIN_FORBIDDEN',
                ),
                $cookiesToSet,
            );
        }

        $request = $request->withAttribute('superadmin_user', $user);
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
        $maxAge = 24 * 3600;
        if (!empty($data['sessionExpiresAt'])) {
            try {
                $diff = (new DateTimeImmutable((string) $data['sessionExpiresAt']))->getTimestamp() - time();
                if ($diff > 60) {
                    $maxAge = $diff;
                }
            } catch (\Throwable) {
                // fallback a 24h
            }
        } elseif (!empty($data['sessionHours'])) {
            $maxAge = (int) floor(max(1, (float) $data['sessionHours']) * 3600);
        }

        $attrs = $this->cookieAttrs($request, $maxAge);
        $cookies = [];
        if (!empty($data['token'])) {
            $cookies[] = sprintf('%s=%s; %s', IdAuthClient::COOKIE_ACCESS, rawurlencode((string) $data['token']), $attrs);
        }
        if (!empty($data['refreshToken'])) {
            $cookies[] = sprintf('%s=%s; %s', IdAuthClient::COOKIE_REFRESH, rawurlencode((string) $data['refreshToken']), $attrs);
        }

        return $cookies;
    }

    /** @return list<string> */
    private function buildClearCookies(ServerRequestInterface $request): array
    {
        $secure = ($this->isProd || $request->getUri()->getScheme() === 'https') ? '; Secure' : '';
        $expired = 'Path=/; HttpOnly; SameSite=Lax; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT' . $secure;
        $cookies = [
            sprintf('%s=; %s', IdAuthClient::COOKIE_ACCESS, $expired),
            sprintf('%s=; %s', IdAuthClient::COOKIE_REFRESH, $expired),
        ];

        $attrs = $this->cookieAttrs($request, 0) . '; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        if (str_contains($attrs, 'Domain=')) {
            $cookies[] = sprintf('%s=; %s', IdAuthClient::COOKIE_ACCESS, $attrs);
            $cookies[] = sprintf('%s=; %s', IdAuthClient::COOKIE_REFRESH, $attrs);
        }

        return $cookies;
    }

    private function cookieAttrs(ServerRequestInterface $request, int $maxAge): string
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

    /** @param list<string> $cookies */
    private function applyCookies(ResponseInterface $response, array $cookies): ResponseInterface
    {
        foreach ($cookies as $cookie) {
            $response = $response->withAddedHeader('Set-Cookie', $cookie);
        }

        return $response;
    }

    private function jsonError(int $status, string $message, string $code): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status);
        $response->getBody()->write((string) json_encode([
            'error' => [
                'code'    => $code,
                'message' => $message,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
