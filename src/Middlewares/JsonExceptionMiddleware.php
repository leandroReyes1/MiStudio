<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Exceptions\AppException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Traduce excepciones de dominio (AppException) a respuestas JSON uniformes:
 *   { "error": { "code": "...", "message": "...", "details": {...} } }
 */
final class JsonExceptionMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly ResponseFactoryInterface $responseFactory)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (AppException $e) {
            $error = ['code' => $e->errorCode(), 'message' => $e->getMessage()];
            if ($e->details() !== []) {
                $error['details'] = $e->details();
            }

            $response = $this->responseFactory->createResponse($e->status());
            $response->getBody()->write((string) json_encode(
                ['error' => $error],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (\Slim\Exception\HttpNotFoundException $e) {
            $path = $request->getUri()->getPath();
            $wantsJson = str_starts_with($path, '/api')
                || str_starts_with($path, '/auth')
                || str_contains($request->getHeaderLine('Accept'), 'application/json');

            if (!$wantsJson && strtoupper($request->getMethod()) === 'GET') {
                return $this->responseFactory->createResponse(302)->withHeader('Location', '/');
            }

            $response = $this->responseFactory->createResponse(404);
            $response->getBody()->write((string) json_encode(
                ['error' => ['code' => 'NOT_FOUND', 'message' => 'Recurso no encontrado.']],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (\PDOException $e) {
            // Errores de base de datos (ej. migración pendiente): se registran en el log y se responde JSON amigable
            error_log(sprintf(
                '[DB Error] %s %s => %s',
                $request->getMethod(),
                $request->getUri()->getPath(),
                $e->getMessage(),
            ));

            $response = $this->responseFactory->createResponse(500);
            $response->getBody()->write((string) json_encode(
                ['error' => [
                    'code'    => 'DB_ERROR',
                    'message' => 'Ocurrió un problema temporal al procesar tu solicitud. Intenta de nuevo en unos momentos.',
                ]],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}
