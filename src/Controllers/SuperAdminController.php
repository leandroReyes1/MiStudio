<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\SuperAdminService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Endpoints privados de MiStudio Control (https://control.mistudio.style). */
final class SuperAdminController extends Controller
{
    public function __construct(private readonly SuperAdminService $service)
    {
    }

    /** GET /api/superadmin/me */
    public function me(Request $request, Response $response): Response
    {
        return $this->json($response, [
            'user' => $request->getAttribute('superadmin_user'),
        ]);
    }

    /** GET /api/superadmin/overview */
    public function overview(Request $request, Response $response): Response
    {
        return $this->json($response, $this->service->overview($request->getQueryParams()));
    }

    /** GET /api/superadmin/subscribers/{id}
     *  @param array<string, string> $args */
    public function subscriberDetail(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->service->subscriberDetail($this->routeId($args)));
    }

    /** POST /api/superadmin/subscribers */
    public function createSubscriber(Request $request, Response $response): Response
    {
        return $this->json($response, $this->service->createSubscriber($this->input($request)), 201);
    }

    /** PATCH /api/superadmin/subscribers/{id}
     *  @param array<string, string> $args */
    public function updateSubscription(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->service->updateSubscription($this->routeId($args), $this->input($request)));
    }

    /** POST /api/superadmin/plans/sync */
    public function syncPlans(Request $request, Response $response): Response
    {
        return $this->json($response, $this->service->updatePlansAndSync($this->input($request)));
    }
}
