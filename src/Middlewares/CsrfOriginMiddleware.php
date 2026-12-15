<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Services\IdAuthClient;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Protección CSRF basada en verificación de Origin / Referer para mutaciones con cookie de sesión.
 *
 * Excepciones explícitas para no romper integraciones externas:
 *  - Webhooks y OAuth de Mercado Pago (/api/mp/webhooks, /api/mp/oauth/callback)
 *  - Endpoints de plataforma autenticados por API Key (/api/platform/*)
 *  - Peticiones sin cookie de sesión (ej. clientes servidor-a-servidor o Bearer JWT)
 */
final class CsrfOriginMiddleware implements MiddlewareInterface
{
    private const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private const SESSION_COOKIES = [
        IdAuthClient::COOKIE_ACCESS,
        IdAuthClient::COOKIE_REFRESH,
        SuperAdminAuthMiddleware::COOKIE_ACCESS,
        SuperAdminAuthMiddleware::COOKIE_REFRESH,
        'mistudio_client_session',
        'citas_client_token',
        'client_session',
    ];

    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly string $baseDomain = '',
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        if (!in_array($method, self::MUTATING_METHODS, true)) {
            return $handler->handle($request);
        }

        $path = $request->getUri()->getPath();
        if (
            str_starts_with($path, '/api/mp/')
            || str_starts_with($path, '/api/platform/')
        ) {
            return $handler->handle($request);
        }

        // Solo valida origen cuando la petición lleva cookies de sesión de navegador
        $cookies = $request->getCookieParams();
        $hasSessionCookie = false;
        foreach (self::SESSION_COOKIES as $name) {
            if (!empty($cookies[$name])) {
                $hasSessionCookie = true;
                break;
            }
        }
        if (!$hasSessionCookie) {
            return $handler->handle($request);
        }

        $origin = trim($request->getHeaderLine('Origin'));
        $referer = trim($request->getHeaderLine('Referer'));
        $source = $origin !== '' ? $origin : $referer;

        // Si el navegador envía Origin o Referer, su host debe coincidir con el host actual o subdominio permitido
        if ($source !== '') {
            $sourceHost = strtolower((string) parse_url($source, PHP_URL_HOST));
            $reqHost = strtolower($request->getUri()->getHost());

            if ($sourceHost === '' || !$this->isAllowedHost($sourceHost, $reqHost)) {
                $response = $this->responseFactory->createResponse(403);
                $response->getBody()->write((string) json_encode([
                    'error' => [
                        'code'    => 'CSRF_ORIGIN_MISMATCH',
                        'message' => 'Solicitud rechazada por validación de origen de seguridad.',
                    ],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
        }

        return $handler->handle($request);
    }

    private function isAllowedHost(string $sourceHost, string $reqHost): bool
    {
        if ($sourceHost === $reqHost) {
            return true;
        }

        $domain = strtolower(ltrim($this->baseDomain, '.'));
        if ($domain !== '' && str_contains($domain, '.')) {
            $sourceMatches = ($sourceHost === $domain || str_ends_with($sourceHost, '.' . $domain));
            $reqMatches = ($reqHost === $domain || str_ends_with($reqHost, '.' . $domain));
            if ($sourceMatches && $reqMatches) {
                return true;
            }
        }

        return false;
    }
}
