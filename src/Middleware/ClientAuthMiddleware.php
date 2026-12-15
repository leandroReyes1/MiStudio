<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Services\ClientGoogleAuthService;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware exclusivo del canal de clientes finales (`/api/client-auth/*`).
 *
 * Aislamiento total:
 *  - Lee ÚNICAMENTE la cookie `mistudio_client_session`.
 *  - Verifica JWT firmado con `CLIENT_JWT_SECRET` y rol estricto `role === "client"`.
 *  - Nunca lee, modifica ni cierra sesiones de Admin/Staff/Superadmin (ID · Access & Identity).
 */
final class ClientAuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ClientGoogleAuthService $googleAuth,
        private readonly ResponseFactoryInterface $responseFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $cookies = $request->getCookieParams();
        $token = is_string($cookies[ClientGoogleAuthService::COOKIE_NAME] ?? null)
            ? trim($cookies[ClientGoogleAuthService::COOKIE_NAME])
            : '';

        if ($token === '') {
            return $this->unauthorized('Inicia sesión como cliente para continuar.');
        }

        $claims = $this->googleAuth->verifySessionToken($token);
        if ($claims === null) {
            return $this->unauthorized('Tu sesión de cliente expiró o no es válida.');
        }

        $tenantId = $request->getAttribute('tenant_id');
        if (!is_int($tenantId) || $tenantId <= 0) {
            return $this->unauthorized('No se pudo identificar el estudio actual.');
        }

        $client = $this->googleAuth->resolveClientFromToken($tenantId, $token);
        if ($client === null) {
            return $this->unauthorized('No se encontró tu cuenta de cliente.');
        }

        $request = $request
            ->withAttribute('client_auth_user', $client)
            ->withAttribute('client_auth_claims', $claims);

        return $handler->handle($request);
    }

    private function unauthorized(string $message): ResponseInterface
    {
        $response = $this->responseFactory->createResponse(401);
        $response->getBody()->write((string) json_encode([
            'error' => [
                'code'    => 'CLIENT_UNAUTHENTICATED',
                'message' => $message,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
    }
}
