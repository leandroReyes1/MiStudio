<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\PromotionService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

final class PromotionController extends Controller
{
    public function __construct(private readonly PromotionService $promotions)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return $this->json($response, $this->promotions->all($this->tenantId($request)));
    }

    /** POST /api/admin/promotions (JSON: promoción con link de YouTube/redes) */
    public function storeLink(Request $request, Response $response): Response
    {
        return $this->json(
            $response,
            $this->promotions->createFromLink($this->tenantId($request), $this->input($request)),
            201,
        );
    }

    /** POST /api/admin/promotions/upload (multipart: foto o video) */
    public function upload(Request $request, Response $response): Response
    {
        $file = $request->getUploadedFiles()['file'] ?? null;
        $fields = (array) ($request->getParsedBody() ?? []);

        return $this->json(
            $response,
            $this->promotions->createFromUpload(
                $this->tenantId($request),
                $file instanceof UploadedFileInterface ? $file : null,
                $fields,
            ),
            201,
        );
    }

    /** @param array<string, string> $args */
    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->promotions->update($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** @param array<string, string> $args */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        $this->promotions->delete($this->tenantId($request), $this->routeId($args));

        return $this->json($response, ['deleted' => true]);
    }
}
