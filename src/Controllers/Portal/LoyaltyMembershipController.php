<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Exceptions\AppException;
use App\Services\ClientAuthService;
use App\Services\LoyaltyService;
use App\Services\MembershipService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Endpoints públicos y autenticados de Tarjetas de Lealtad y Membresías en el Portal Cliente. */
final class LoyaltyMembershipController extends Controller
{
    private const COOKIE = 'citas_client_token';

    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly MembershipService $memberships,
        private readonly ClientAuthService $clientAuth,
    ) {
    }

    /** GET /api/public/loyalty-cards */
    public function loyaltyCards(Request $request, Response $response): Response
    {
        $client = $this->currentClient($request);
        $clientId = $client !== null ? (int) $client['id'] : null;

        return $this->json($response, $this->loyalty->listForClient($this->tenantId($request), $clientId));
    }

    /** GET /api/public/memberships */
    public function memberships(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $client = $this->currentClient($request);

        return $this->json($response, [
            'catalog' => $this->memberships->list($tenantId, onlyActive: true),
            'mine'    => $client !== null ? $this->memberships->listForClient($tenantId, (int) $client['id']) : [],
        ]);
    }

    /** POST /api/public/memberships/{id}/purchase
     *  @param array<string, string> $args */
    public function purchaseMembership(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->memberships->initiatePurchase($this->tenantId($request), (int) $client['id'], $this->routeId($args)),
            201,
        );
    }

    /** POST /api/public/client-memberships/{id}/pay
     *  @param array<string, string> $args */
    public function payMembership(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->memberships->payWithMercadoPago(
                $this->tenantId($request),
                (int) $client['id'],
                $this->routeId($args),
                $this->input($request),
            ),
        );
    }

    /** POST /api/public/client-memberships/{id}/book
     *  @param array<string, string> $args */
    public function bookMembershipSessions(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->memberships->bookSessions(
                $this->tenantId($request),
                (int) $client['id'],
                $this->routeId($args),
                $this->input($request),
            ),
            201,
        );
    }

    /** @return array<string, mixed>|null */
    private function currentClient(Request $request): ?array
    {
        $cookies = $request->getCookieParams();
        $tenantId = $this->tenantId($request);

        foreach (['mistudio_client_session', self::COOKIE] as $cookieName) {
            $token = $cookies[$cookieName] ?? null;
            if (is_string($token) && trim($token) !== '') {
                $client = $this->clientAuth->fromToken($tenantId, trim($token));
                if ($client !== null) {
                    return $client;
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function requireClient(Request $request): array
    {
        return $this->currentClient($request)
            ?? throw new AppException('Inicia sesión con tu cuenta de cliente para continuar.', 401, 'CLIENT_UNAUTHENTICATED');
    }
}
