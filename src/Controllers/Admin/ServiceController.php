<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\ServiceCatalogService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ServiceController extends Controller
{
    public function __construct(private readonly ServiceCatalogService $catalog)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return $this->json($response, $this->catalog->all($this->tenantId($request)));
    }

    /** @param array<string, string> $args */
    public function show(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->catalog->get($this->tenantId($request), $this->routeId($args)));
    }

    public function store(Request $request, Response $response): Response
    {
        return $this->json($response, $this->catalog->create($this->tenantId($request), $this->input($request)), 201);
    }

    /** @param array<string, string> $args */
    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->catalog->update($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** @param array<string, string> $args */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->catalog->delete($this->tenantId($request), $this->routeId($args)));
    }

    public function categories(Request $request, Response $response): Response
    {
        return $this->json($response, $this->catalog->listCategories($this->tenantId($request)));
    }

    public function storeCategory(Request $request, Response $response): Response
    {
        return $this->json($response, $this->catalog->createCategory($this->tenantId($request), $this->input($request)), 201);
    }

    /** @param array<string, string> $args */
    public function destroyCategory(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->catalog->deleteCategory($this->tenantId($request), $this->routeId($args)));
    }
}
