<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\CallService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class CallController extends Controller
{
    public function __construct(private readonly CallService $calls)
    {
    }

    /** GET /api/admin/calls/poll?call_id= */
    public function poll(Request $request, Response $response): Response
    {
        $rawId = $request->getQueryParams()['call_id'] ?? null;
        $callId = is_numeric($rawId) ? (int) $rawId : null;

        return $this->json($response, $this->calls->pollForAdmin($this->tenantId($request), $callId));
    }

    /** POST /api/admin/clients/{id}/calls
     *  @param array<string, string> $args */
    public function store(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->calls->startFromAdmin($this->tenantId($request), $this->routeId($args), $this->input($request)),
            201,
        );
    }

    /** POST /api/admin/calls/{id}/answer
     *  @param array<string, string> $args */
    public function answer(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->calls->answer($this->tenantId($request), $this->routeId($args), 'admin', null, $this->input($request)),
        );
    }

    /** POST /api/admin/calls/{id}/ice
     *  @param array<string, string> $args */
    public function ice(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->calls->addIce($this->tenantId($request), $this->routeId($args), 'admin', null, $this->input($request)),
        );
    }

    /** POST /api/admin/calls/{id}/end
     *  @param array<string, string> $args */
    public function end(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->calls->end($this->tenantId($request), $this->routeId($args), 'admin', null, $this->input($request)),
        );
    }
}
