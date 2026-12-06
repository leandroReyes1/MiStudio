<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Repositories\GalleryRepository;
use App\Services\TenantMediaService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Gestión de la galería / carrusel de trabajos desde el panel admin.
 */
final class GalleryController extends Controller
{
    public function __construct(
        private readonly GalleryRepository $gallery,
        private readonly TenantMediaService $media,
    ) {
    }

    /** GET /api/admin/gallery */
    public function index(Request $request, Response $response): Response
    {
        return $this->json($response, $this->gallery->listByTenant($this->tenantId($request)));
    }

    /** POST /api/admin/gallery  (multipart/form-data: file, opcional title) */
    public function store(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $file = $request->getUploadedFiles()['file'] ?? null;
        $params = (array) ($request->getParsedBody() ?? []);
        $title = isset($params['title']) && is_string($params['title']) ? trim($params['title']) : null;

        $created = $this->media->storeGalleryImage(
            $tenantId,
            $file instanceof UploadedFileInterface ? $file : null,
            $title,
        );

        return $this->json($response, $created, 201);
    }

    /** DELETE /api/admin/gallery/{id} */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        $tenantId = $this->tenantId($request);
        $id = (int) $args['id'];

        $this->media->removeGalleryImage($tenantId, $id);

        return $this->json($response, ['message' => 'Foto eliminada correctamente.']);
    }

    /** PUT /api/admin/gallery/reorder */
    public function reorder(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $input = $this->input($request);
        $ids = is_array($input['ids'] ?? null) ? array_map('intval', $input['ids']) : [];

        $this->gallery->reorder($tenantId, $ids);

        return $this->json($response, $this->gallery->listByTenant($tenantId));
    }
}
