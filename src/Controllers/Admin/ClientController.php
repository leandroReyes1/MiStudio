<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\ClientService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ClientController extends Controller
{
    public function __construct(private readonly ClientService $clients)
    {
    }

    /** GET /api/admin/clients?q=&page=&per_page= */
    public function index(Request $request, Response $response): Response
    {
        $result = $this->clients->list($this->tenantId($request), $request->getQueryParams());

        return $this->json($response, $result['clients'], 200, $result['meta']);
    }

    /** @param array<string, string> $args */
    public function show(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->clients->get($this->tenantId($request), $this->routeId($args)));
    }

    /** @param array<string, string> $args */
    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->clients->update($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }
}
