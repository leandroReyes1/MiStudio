<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\ProductService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

final class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return $this->json($response, $this->products->all($this->tenantId($request)));
    }

    public function store(Request $request, Response $response): Response
    {
        return $this->json($response, $this->products->create($this->tenantId($request), $this->input($request)), 201);
    }

    /** @param array<string, string> $args */
    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->products->update($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** @param array<string, string> $args */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        $this->products->delete($this->tenantId($request), $this->routeId($args));

        return $this->json($response, ['deleted' => true]);
    }

    /** @param array<string, string> $args */
    public function uploadImage(Request $request, Response $response, array $args): Response
    {
        $file = $request->getUploadedFiles()['file'] ?? null;

        return $this->json($response, $this->products->uploadImage(
            $this->tenantId($request),
            $this->routeId($args),
            $file instanceof UploadedFileInterface ? $file : null,
        ));
    }

    /** @param array<string, string> $args */
    public function deleteImage(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->products->deleteImage($this->tenantId($request), $this->routeId($args)));
    }
}
