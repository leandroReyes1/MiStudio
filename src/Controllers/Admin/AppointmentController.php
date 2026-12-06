<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly AvailabilityService $availability,
    ) {
    }

    /** GET /api/admin/agenda/month-availability?month=YYYY-MM&staff_id= */
    public function monthAvailability(Request $request, Response $response): Response
    {
        return $this->json(
            $response,
            $this->availability->monthAvailability($this->tenantId($request), $request->getQueryParams()),
        );
    }

    /** GET /api/admin/appointments?date=&date_to=&staff_id=&status= */
    public function index(Request $request, Response $response): Response
    {
        $result = $this->appointments->list($this->tenantId($request), $request->getQueryParams());

        return $this->json($response, $result['appointments'], 200, [
            'summary' => $result['summary'],
            'filters' => $result['filters'],
        ]);
    }

    /** @param array<string, string> $args */
    public function show(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->appointments->get($this->tenantId($request), $this->routeId($args)));
    }

    /** POST /api/admin/appointments (cita manual) */
    public function store(Request $request, Response $response): Response
    {
        return $this->json(
            $response,
            $this->appointments->createManual($this->tenantId($request), $this->input($request)),
            201,
        );
    }

    /** PATCH /api/admin/appointments/{id}/status  { "status": "confirmed" }
     *  @param array<string, string> $args */
    public function updateStatus(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->appointments->changeStatus($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }
}
