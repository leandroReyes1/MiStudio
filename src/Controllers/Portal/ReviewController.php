<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Exceptions\AppException;
use App\Services\ClientAuthService;
use App\Services\ReviewService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Endpoints públicos y autenticados de Comentarios y Estrellas en el Portal Cliente. */
final class ReviewController extends Controller
{
    private const COOKIE = 'citas_client_token';

    public function __construct(
        private readonly ReviewService $reviews,
        private readonly ClientAuthService $clientAuth,
    ) {
    }

    /** GET /api/public/reviews */
    public function index(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $client = $this->currentClient($request, $tenantId);

        return $this->json($response, $this->reviews->publicData($tenantId, $client));
    }

    /** POST /api/public/reviews */
    public function store(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $client = $this->currentClient($request, $tenantId);
        if ($client === null) {
            throw new AppException('Inicia sesión en tu cuenta de cliente para publicar un comentario.', 401, 'CLIENT_AUTH_REQUIRED');
        }

        return $this->json(
            $response,
            $this->reviews->submitByClient($tenantId, $client, $this->input($request)),
            201,
        );
    }

    /** @return array<string, mixed>|null */
    private function currentClient(Request $request, int $tenantId): ?array
    {
        $cookies = $request->getCookieParams();
        $token = is_string($cookies[self::COOKIE] ?? null) ? trim($cookies[self::COOKIE]) : '';
        if ($token === '') {
            $auth = $request->getHeaderLine('Authorization');
            if (preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
                $token = $m[1];
            }
        }
        if ($token === '') {
            return null;
        }

        return $this->clientAuth->fromToken($tenantId, $token);
    }
}
