<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Exceptions\AppException;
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
        $cookies = $request->getCookieParams();
        $client = null;
        foreach (['mistudio_client_session', self::COOKIE] as $cookieName) {
            $token = $cookies[$cookieName] ?? null;
            if (is_string($token) && trim($token) !== '') {
                $client = $this->auth->fromToken($tenantId, trim($token));
                if ($client !== null) {
                    break;
                }
            }
        }
        if ($client === null) {
            throw new AppException(
                'Inicia sesión o crea tu cuenta para comprar productos y guardar tus direcciones.',
                401,
                'UNAUTHENTICATED',
            );
        }

        $clientId = (int) $client['id'];
        $globalUserId = isset($client['global_user_id']) ? (int) $client['global_user_id'] : null;

        $receipt = $this->orders->createPublic($tenantId, $this->input($request), $clientId, $globalUserId);

        return $this->json($response, $receipt, 201);
    }
}
