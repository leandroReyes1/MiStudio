<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Exceptions\ForbiddenException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Control granular de módulos para usuarios con rol `staff`.
 *
 * - Los roles administrativos (`admin`, `owner`, `studio_owner`, `superadmin`) tienen acceso total.
 * - Los usuarios `staff` solo pasan si el administrador les otorgó el permiso del módulo en `staff.auth_permissions`.
 */
final class StaffPermissionMiddleware implements MiddlewareInterface
{
    private const ADMIN_ROLES = ['admin', 'owner', 'studio_owner', 'superadmin'];

    /** @var list<string> */
    private readonly array $permissions;

    /** @param string|list<string> $permission */
    public function __construct(string|array $permission)
    {
        $this->permissions = is_array($permission) ? array_values($permission) : [$permission];
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $role = $request->getAttribute('user_role');

        if (is_string($role) && in_array($role, self::ADMIN_ROLES, true)) {
            return $handler->handle($request);
        }

        if ($role === 'staff') {
            $perms = $request->getAttribute('staff_permissions');
            if (is_array($perms)) {
                foreach ($this->permissions as $allowed) {
                    if (in_array($allowed, $perms, true)) {
                        return $handler->handle($request);
                    }
                }
            }
        }

        throw new ForbiddenException('No tienes permiso para acceder a este módulo.');
    }
}
