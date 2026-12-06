<?php

declare(strict_types=1);

namespace App\Controllers;

use LogicException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Base de controladores delgados: extraen datos del Request, delegan al
 * Service y serializan. Formato de éxito: { "data": ..., "meta"?: ... }
 */
abstract class Controller
{
    /** @param array<string, mixed> $meta */
    protected function json(Response $response, mixed $data, int $status = 200, array $meta = []): Response
    {
        $payload = ['data' => $data];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        $response->getBody()->write(json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
        ));

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    protected function tenantId(Request $request): int
    {
        $tenantId = $request->getAttribute('tenant_id');
        if (!is_int($tenantId)) {
            throw new LogicException('tenant_id no resuelto: el middleware de tenant no se ejecutó.');
        }

        return $tenantId;
    }

    /** @return array<string, mixed> */
    protected function input(Request $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    /** @param array<string, string> $args */
    protected function routeId(array $args, string $key = 'id'): int
    {
        return (int) $args[$key];
    }
}
