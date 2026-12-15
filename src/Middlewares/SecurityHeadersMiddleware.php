<?php

declare(strict_types=1);

namespace App\Middlewares;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Cabeceras de seguridad HTTP globales + protección anti-caché en vistas/APIs privadas
 * + bloqueo temprano de path traversal.
 *
 * Compatible con:
 *  - ID · Access & Identity (https://id.leanjr.tech)
 *  - Mercado Pago Bricks / SDK / OAuth / Webhooks (*.mercadopago.com, *.mercadopago.com.mx, *.mlstatic.com)
 *  - Tailwind CDN, Alpine.js, Google Fonts, Google Sign-In, QR API y llamadas WebRTC.
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly bool $isProd,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }

        // Bloqueo temprano de intentos de path traversal o caracteres nulos en la ruta
        $rawTarget = $request->getRequestTarget();
        $decodedTarget = rawurldecode($rawTarget);
        if (
            str_contains($rawTarget, "\0")
            || str_contains($decodedTarget, "\0")
            || preg_match('#(?:^|/)\.\.(?:/|$|\\\)#', $decodedTarget) === 1
            || preg_match('#(?:^|/)\\.(?!well-known/)#i', $request->getUri()->getPath()) === 1
        ) {
            $resp = $this->responseFactory->createResponse(400);
            $resp->getBody()->write((string) json_encode([
                'error' => ['code' => 'BAD_REQUEST', 'message' => 'Ruta no permitida.'],
            ], JSON_UNESCAPED_UNICODE));

            return $this->applyHeaders($request, $resp->withHeader('Content-Type', 'application/json; charset=utf-8'));
        }

        $response = $handler->handle($request);

        return $this->applyHeaders($request, $response);
    }

    private function applyHeaders(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $isHttps = $this->isProd
            || $request->getUri()->getScheme() === 'https'
            || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https';

        $response = $response
            ->withoutHeader('X-Powered-By')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'SAMEORIGIN')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups')
            ->withHeader(
                'Permissions-Policy',
                'camera=(self), geolocation=(), microphone=(self), payment=*'
            );

        if ($isHttps) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // CSP en respuestas HTML (no afecta respuestas JSON/webhooks de MP o ID)
        $contentType = strtolower($response->getHeaderLine('Content-Type'));
        if ($contentType === '' || str_contains($contentType, 'text/html')) {
            $csp = implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'self'",
                "form-action 'self' https://auth.mercadopago.com.mx https://www.mercadopago.com.mx https://*.mercadopago.com https://*.mercadopago.com.mx https://*.mercadolibre.com",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://challenges.cloudflare.com https://sdk.mercadopago.com https://api.mercadopago.com https://*.mercadopago.com https://*.mercadopago.com.mx https://*.mercadolibre.com https://*.mercadolibre.com.mx https://http2.mlstatic.com https://*.mlstatic.com https://accounts.google.com https://apis.google.com",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://accounts.google.com https://*.mercadopago.com https://*.mercadopago.com.mx https://*.mercadolibre.com https://http2.mlstatic.com https://*.mlstatic.com",
                "font-src 'self' data: https://fonts.gstatic.com https://http2.mlstatic.com https://*.mlstatic.com",
                "img-src 'self' data: blob: https: https://http2.mlstatic.com https://*.mercadopago.com https://*.mercadolibre.com",
                "media-src 'self' blob: data: https:",
                "worker-src 'self' blob:",
                "child-src 'self' blob: https://challenges.cloudflare.com https://sdk.mercadopago.com https://api.mercadopago.com https://*.mercadopago.com https://*.mercadopago.com.mx https://*.mercadolibre.com https://*.mercadolibre.com.mx https://http2.mlstatic.com https://*.mlstatic.com",
                "connect-src 'self' https://id.leanjr.tech https://challenges.cloudflare.com https://api.mercadopago.com https://sdk.mercadopago.com https://*.mercadopago.com https://*.mercadopago.com.mx https://*.mercadolibre.com https://*.mercadolibre.com.mx https://http2.mlstatic.com https://*.mlstatic.com https://api.qrserver.com https://accounts.google.com",
                "frame-src 'self' https://challenges.cloudflare.com https://maps.google.com https://www.google.com https://sdk.mercadopago.com https://api.mercadopago.com https://*.mercadopago.com https://*.mercadopago.com.mx https://*.mercadolibre.com https://*.mercadolibre.com.mx https://http2.mlstatic.com https://*.mlstatic.com https://accounts.google.com https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://www.instagram.com https://www.tiktok.com https://www.facebook.com",
            ]);
            $response = $response->withHeader('Content-Security-Policy', $csp);
        }

        // Anti-caché / anti-bfcache estricto en vistas y endpoints privados o de autenticación
        if ($this->isSensitivePath($path)) {
            $response = $response
                ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
                ->withHeader('Pragma', 'no-cache')
                ->withHeader('Expires', '0');
        }

        return $response;
    }

    private function isSensitivePath(string $path): bool
    {
        if (preg_match('#^(/(?:s/)?[a-z0-9-]+)?/(admin|login)(/|$)#i', $path) === 1) {
            return true;
        }

        foreach (['/api/admin', '/auth', '/api/auth', '/change-password', '/forgot-password', '/reset-password', '/api/client-auth', '/api/public/me', '/api/public/auth', '/api/platform'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }
}
