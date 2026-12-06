<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Exceptions\ForbiddenException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Autorización por rol. Lee el atributo `user_role` publicado por el
 * middleware de autenticación (hoy MockTenantMiddleware, mañana JWT).
 */
final class RoleMiddleware implements MiddlewareInterface
{
    /** @param list<string> $allowedRoles */
    public function __construct(private readonly array $allowedRoles)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $role = $request->getAttribute('user_role');

        if (!is_string($role) || !in_array($role, $this->allowedRoles, true)) {
            throw new ForbiddenException();
        }

        return $handler->handle($request);
    }
}
