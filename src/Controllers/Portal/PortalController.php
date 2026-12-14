<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Repositories\GalleryRepository;
use App\Services\AvailabilityService;
use App\Services\ProductService;
use App\Services\PromotionService;
use App\Services\ReviewService;
use App\Services\ServiceCatalogService;
use App\Services\StaffService;
use App\Services\TenantSettingsService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Lecturas públicas del portal de reservas. */
final class PortalController extends Controller
{
    public function __construct(
        private readonly TenantSettingsService $settings,
        private readonly ServiceCatalogService $catalog,
        private readonly StaffService $staff,
        private readonly AvailabilityService $availability,
        private readonly GalleryRepository $gallery,
        private readonly ProductService $products,
        private readonly PromotionService $promotions,
        private readonly ReviewService $reviews,
    ) {
    }

    /** GET /api/public/config */
    public function config(Request $request, Response $response): Response
    {
        $tenant = $request->getAttribute('tenant');
        $config = $this->settings->publicConfig($tenant);
        $config['reviews_summary'] = $this->reviews->publicBadge((int) $tenant['id']);

        return $this->json($response, $config);
    }

    /** GET /api/public/gallery */
    public function gallery(Request $request, Response $response): Response
    {
        return $this->json($response, $this->gallery->listByTenant($this->tenantId($request)));
    }

    /** GET /api/public/products */
    public function products(Request $request, Response $response): Response
    {
        return $this->json($response, $this->products->publicList($this->tenantId($request)));
    }

    /** GET /api/public/promotions */
    public function promotions(Request $request, Response $response): Response
    {
        return $this->json($response, $this->promotions->publicList($this->tenantId($request)));
    }

    /** GET /api/public/services */
    public function services(Request $request, Response $response): Response
    {
        return $this->json($response, $this->catalog->publicCatalog($this->tenantId($request)));
    }

    /** GET /api/public/staff */
    public function staff(Request $request, Response $response): Response
    {
        return $this->json($response, $this->staff->publicList($this->tenantId($request)));
    }

    /** GET /api/public/availability?date=YYYY-MM-DD&service_id=1[&staff_id=2] */
    public function availability(Request $request, Response $response): Response
    {
        return $this->json($response, $this->availability->forDate($this->tenantId($request), $request->getQueryParams()));
    }
}
