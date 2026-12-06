<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Services\ClientAuthService;
use App\Services\OrderService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class OrderController extends Controller
{
    private const COOKIE = 'citas_client_token';

    public function __construct(
        private readonly OrderService $orders,
        private readonly ClientAuthService $auth,
    ) {
    }

    /** POST /api/public/orders */
    public function store(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $token = $request->getCookieParams()[self::COOKIE] ?? null;
        $client = $this->auth->fromToken($tenantId, is_string($token) ? $token : null);
        $clientId = $client !== null ? (int) $client['id'] : null;

        $receipt = $this->orders->createPublic($tenantId, $this->input($request), $clientId);

        return $this->json($response, $receipt, 201);
    }
}
