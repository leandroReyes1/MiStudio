<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\MembershipService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Gestión de Membresías en el Panel Admin (permiso 'promotions'). */
final class MembershipController extends Controller
{
    public function __construct(private readonly MembershipService $memberships)
    {
    }

    /** GET /api/admin/memberships */
    public function index(Request $request, Response $response): Response
    {
        return $this->json($response, $this->memberships->list($this->tenantId($request)));
    }

    /** POST /api/admin/memberships */
    public function store(Request $request, Response $response): Response
    {
        return $this->json($response, $this->memberships->create($this->tenantId($request), $this->input($request)), 201);
    }

    /** PUT /api/admin/memberships/{id}
     *  @param array<string, string> $args */
    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->memberships->update($this->tenantId($request), $this->routeId($args), $this->input($request)));
    }

    /** DELETE /api/admin/memberships/{id}
     *  @param array<string, string> $args */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->memberships->delete($this->tenantId($request), $this->routeId($args)));
    }
}
