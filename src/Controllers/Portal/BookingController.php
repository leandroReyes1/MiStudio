<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Services\AppointmentService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class BookingController extends Controller
{
    public function __construct(private readonly AppointmentService $appointments)
    {
    }

    /**
     * POST /api/public/appointments
     * { service_id, staff_id|null, date, start_time, client_name, client_phone, client_notes? }
     */
    public function store(Request $request, Response $response): Response
    {
        $receipt = $this->appointments->createPublic($this->tenantId($request), $this->input($request));

        return $this->json($response, $receipt, 201);
    }
}
