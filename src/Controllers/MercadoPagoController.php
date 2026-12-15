<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\AppException;
use App\Services\ClientAuthService;
use App\Services\MercadoPagoService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Endpoints de Mercado Pago: OAuth Marketplace, Webhooks y Cobros por estética. */
final class MercadoPagoController extends Controller
{
    private const CLIENT_COOKIE = 'citas_client_token';

    public function __construct(
        private readonly MercadoPagoService $mp,
        private readonly ClientAuthService $clientAuth,
    ) {
    }

    /** GET /api/admin/mp/oauth/url */
    public function oauthUrl(Request $request, Response $response): Response
    {
        return $this->json($response, ['url' => $this->mp->oauthAuthorizeUrl($this->tenantId($request))]);
    }

    /** POST /api/admin/mp/oauth/manual-dev (solo desarrollo) */
    public function connectManualDev(Request $request, Response $response): Response
    {
        return $this->json($response, $this->mp->connectManualDev($this->tenantId($request), $this->input($request)));
    }

    /** DELETE /api/admin/mp/oauth */
    public function disconnect(Request $request, Response $response): Response
    {
        $this->mp->disconnectOAuth($this->tenantId($request));

        return $this->json($response, ['connected' => false]);
    }

    /** GET /api/mp/oauth/callback?code=&state= */
    public function oauthCallback(Request $request, Response $response): Response
    {
        $q = $request->getQueryParams();
        $result = $this->mp->handleOAuthCallback((string) ($q['code'] ?? ''), (string) ($q['state'] ?? ''));

        if (str_contains($request->getHeaderLine('Accept'), 'application/json')) {
            return $this->json($response, $result);
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $result['redirect_url']);
    }

    /** POST /api/mp/sync-plans */
    public function syncPlans(Request $request, Response $response): Response
    {
        $key = $request->getHeaderLine('X-Service-Key') ?: null;

        return $this->json($response, $this->mp->syncPlans($this->input($request), $key));
    }

    /** POST /api/mp/webhooks */
    public function webhook(Request $request, Response $response): Response
    {
        $xSignature = $request->getHeaderLine('x-signature') ?: null;
        $xRequestId = $request->getHeaderLine('x-request-id') ?: null;

        return $this->json(
            $response,
            $this->mp->handleWebhook($this->input($request), $request->getQueryParams(), $xSignature, $xRequestId),
        );
    }

    /** POST /api/public/appointments/{id}/pay
     *  @param array<string, string> $args */
    public function payAppointment(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->mp->payAppointmentDeposit($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** POST /api/public/orders/{id}/pay
     *  @param array<string, string> $args */
    public function payOrder(Request $request, Response $response, array $args): Response
    {
        return $this->json(
            $response,
            $this->mp->payProductOrder($this->tenantId($request), $this->routeId($args), $this->input($request)),
        );
    }

    /** POST /api/public/orders/{id}/preference
     *  @param array<string, string> $args */
    public function createOrderPreference(Request $request, Response $response, array $args): Response
    {
        $tenantId = $this->tenantId($request);
        $client = $this->resolveClient($request, $tenantId);
        $input = $this->input($request);
        if ($client !== null && empty($input['payer_email']) && !empty($client['email'])) {
            $input['payer_email'] = $client['email'];
        }

        return $this->json(
            $response,
            $this->mp->createProductOrderPreference($tenantId, $this->routeId($args), $input),
        );
    }

    /** GET /api/public/orders/{id}/status
     *  @param array<string, string> $args */
    public function orderStatus(Request $request, Response $response, array $args): Response
    {
        $tenantId = $this->tenantId($request);
        $client = $this->resolveClient($request, $tenantId);
        if ($client === null) {
            throw new AppException('Inicia sesión para consultar el estado de tu pedido.', 401, 'UNAUTHENTICATED');
        }

        return $this->json(
            $response,
            $this->mp->getProductOrderPaymentStatus($tenantId, $this->routeId($args), (int) $client['id']),
        );
    }

    /** @return array<string, mixed>|null */
    private function resolveClient(Request $request, int $tenantId): ?array
    {
        $cookies = $request->getCookieParams();
        foreach (['mistudio_client_session', self::CLIENT_COOKIE] as $cookieName) {
            $token = is_string($cookies[$cookieName] ?? null) ? trim($cookies[$cookieName]) : '';
            if ($token !== '') {
                $client = $this->clientAuth->fromToken($tenantId, $token);
                if ($client !== null) {
                    return $client;
                }
            }
        }

        return null;
    }
}
