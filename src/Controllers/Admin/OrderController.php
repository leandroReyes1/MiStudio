<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\OrderService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders)
    {
    }

    /** GET /api/admin/orders */
    public function index(Request $request, Response $response): Response
    {
        $result = $this->orders->list($this->tenantId($request), $request->getQueryParams());

        return $this->json($response, $result['orders'], 200, ['summary' => $result['summary']]);
    }

    /** PATCH /api/admin/orders/{id}/status
     *  @param array<string, string> $args */
    public function updateStatus(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->orders->changeStatus($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }
}
