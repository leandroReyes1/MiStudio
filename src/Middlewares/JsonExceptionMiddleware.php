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
        }
    }
}
