<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Services\LoyaltyService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Gestión de Tarjetas de Lealtad y Escáner QR en el Panel Admin (permiso 'promotions'). */
final class LoyaltyController extends Controller
{
    public function __construct(private readonly LoyaltyService $loyalty)
    {
    }

    /** GET /api/admin/loyalty-cards */
    public function index(Request $request, Response $response): Response
    {
        return $this->json($response, $this->loyalty->listCards($this->tenantId($request)));
    }

    /** POST /api/admin/loyalty-cards */
    public function store(Request $request, Response $response): Response
    {
        return $this->json($response, $this->loyalty->createCard($this->tenantId($request), $this->input($request)), 201);
    }

    /** PUT /api/admin/loyalty-cards/{id}
     *  @param array<string, string> $args */
    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->loyalty->updateCard($this->tenantId($request), $this->routeId($args), $this->input($request)));
    }

    /** DELETE /api/admin/loyalty-cards/{id}
     *  @param array<string, string> $args */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->loyalty->deleteCard($this->tenantId($request), $this->routeId($args)));
    }

    /** POST /api/admin/loyalty-cards/icon */
    public function uploadIcon(Request $request, Response $response): Response
    {
        $files = $request->getUploadedFiles();
        $file = $files['file'] ?? null;

        return $this->json($response, $this->loyalty->uploadStampIcon($this->tenantId($request), $file), 201);
    }

    /** POST /api/admin/loyalty/scan */
    public function inspectQr(Request $request, Response $response): Response
    {
        $in = $this->input($request);

        return $this->json($response, $this->loyalty->inspectQr($this->tenantId($request), (string) ($in['qr_token'] ?? '')));
    }

    /** POST /api/admin/loyalty/stamp */
    public function stampQr(Request $request, Response $response): Response
    {
        $in = $this->input($request);
        $authUser = $request->getAttribute('auth_user');
        $actor = is_array($authUser) ? trim((string) ($authUser['name'] ?? $authUser['email'] ?? '')) : '';

        return $this->json(
            $response,
            $this->loyalty->stampByQr(
                $this->tenantId($request),
                (string) ($in['qr_token'] ?? ''),
                isset($in['notes']) ? (string) $in['notes'] : null,
                $actor !== '' ? $actor : 'Administrador',
            ),
        );
    }

    /** POST /api/admin/loyalty/redeem */
    public function redeemQr(Request $request, Response $response): Response
    {
        $in = $this->input($request);
        $authUser = $request->getAttribute('auth_user');
        $actor = is_array($authUser) ? trim((string) ($authUser['name'] ?? $authUser['email'] ?? '')) : '';

        return $this->json(
            $response,
            $this->loyalty->redeemByQr(
                $this->tenantId($request),
                (string) ($in['qr_token'] ?? ''),
                $actor !== '' ? $actor : 'Administrador',
            ),
        );
    }
}
