<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middlewares\SuperAdminAuthMiddleware;
use App\Services\IdAuthClient;
use App\Services\SuperAdminService;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Endpoints privados de MiStudio Control (https://control.mistudio.style). */
final class SuperAdminController extends Controller
{
    /** @param list<string> $allowedEmails */
    public function __construct(
        private readonly SuperAdminService $service,
        private readonly IdAuthClient $idAuth,
        private readonly array $allowedEmails,
        private readonly bool $isProd,
    ) {
    }

    /** POST /api/superadmin/login — usa cookies host-only aisladas (control_session) */
    public function login(Request $request, Response $response): Response
    {
        $in = $this->input($request);
        $identifier = trim((string) ($in['identifier'] ?? ''));
        $password = (string) ($in['password'] ?? '');

        if ($identifier === '' || $password === '') {
            return $this->errorJson($response, 422, 'MISSING_CREDENTIALS', 'Ingresa tu correo y contraseña de ID.');
        }

        $res = $this->idAuth->login($identifier, $password);
        if (!$res['ok']) {
            $msg = (string) ($res['data']['error'] ?? $res['data']['message'] ?? 'Credenciales inválidas.');

            return $this->errorJson($response, $res['status'] >= 400 ? $res['status'] : 401, 'INVALID_CREDENTIALS', $msg);
        }

        $data = $res['data'];
        $user = is_array($data['user'] ?? null) ? $data['user'] : [];
        $email = strtolower(trim((string) ($user['email'] ?? '')));

        if ($this->allowedEmails === [] || $email === '' || !in_array($email, $this->allowedEmails, true)) {
            // Revoca inmediatamente en ID la sesión recién creada si no está autorizada para Control
            $this->idAuth->logout((string) ($data['refreshToken'] ?? ''), (string) ($data['token'] ?? ''));

            return $this->errorJson(
                $response,
                403,
                'SUPERADMIN_FORBIDDEN',
                'Tu cuenta (' . ($email !== '' ? $email : 'sin correo') . ') no tiene permisos para acceder a MiStudio Control.',
            );
        }

        $response = $this->attachControlCookies($request, $response, $data);

        return $this->json($response, ['user' => $user]);
    }

    /** POST /api/superadmin/logout — cierra únicamente la sesión de MiStudio Control */
    public function logout(Request $request, Response $response): Response
    {
        $cookies = $request->getCookieParams();
        $access = trim((string) ($cookies[SuperAdminAuthMiddleware::COOKIE_ACCESS] ?? ''));
        $refresh = trim((string) ($cookies[SuperAdminAuthMiddleware::COOKIE_REFRESH] ?? ''));

        if ($this->idAuth->isConfigured() && ($access !== '' || $refresh !== '')) {
            $this->idAuth->logout($refresh !== '' ? $refresh : null, $access !== '' ? $access : null);
        }

        $secure = ($this->isProd || $request->getUri()->getScheme() === 'https') ? '; Secure' : '';
        $expired = 'Path=/; HttpOnly; SameSite=Lax; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT' . $secure;

        $response = $response
            ->withAddedHeader('Set-Cookie', sprintf('%s=; %s', SuperAdminAuthMiddleware::COOKIE_ACCESS, $expired))
            ->withAddedHeader('Set-Cookie', sprintf('%s=; %s', SuperAdminAuthMiddleware::COOKIE_REFRESH, $expired));

        return $this->json($response, ['ok' => true]);
    }

    /** GET /api/superadmin/me */
    public function me(Request $request, Response $response): Response
    {
        return $this->json($response, [
            'user' => $request->getAttribute('superadmin_user'),
        ]);
    }

    /** GET /api/superadmin/overview */
    public function overview(Request $request, Response $response): Response
    {
        return $this->json($response, $this->service->overview($request->getQueryParams()));
    }

    /** GET /api/superadmin/subscribers/{id}
     *  @param array<string, string> $args */
    public function subscriberDetail(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->service->subscriberDetail($this->routeId($args)));
    }

    /** POST /api/superadmin/subscribers */
    public function createSubscriber(Request $request, Response $response): Response
    {
        return $this->json($response, $this->service->createSubscriber($this->input($request)), 201);
    }

    /** PATCH /api/superadmin/subscribers/{id}
     *  @param array<string, string> $args */
    public function updateSubscription(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->service->updateSubscription($this->routeId($args), $this->input($request)));
    }

    /** DELETE /api/superadmin/subscribers/{id}
     *  @param array<string, string> $args */
    public function deleteSubscriber(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->service->deleteSubscriber($this->routeId($args)));
    }

    /** POST /api/superadmin/subscribers/{id}/record-payment
     *  @param array<string, string> $args */
    public function recordExternalPayment(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->service->recordExternalPayment($this->routeId($args), $this->input($request)));
    }

    /** POST /api/superadmin/subscribers/{id}/resend-credentials
     *  @param array<string, string> $args */
    public function resendCredentials(Request $request, Response $response, array $args): Response
    {
        return $this->json($response, $this->service->resendCredentials($this->routeId($args)));
    }

    /** POST /api/superadmin/plans/sync */
    public function syncPlans(Request $request, Response $response): Response
    {
        return $this->json($response, $this->service->updatePlansAndSync($this->input($request)));
    }

    /** @param array<string, mixed> $data */
    private function attachControlCookies(Request $request, Response $response, array $data): Response
    {
        $maxAge = 12 * 3600;
        if (!empty($data['sessionExpiresAt'])) {
            try {
                $diff = (new DateTimeImmutable((string) $data['sessionExpiresAt']))->getTimestamp() - time();
                if ($diff > 60) {
                    $maxAge = min(12 * 3600, $diff);
                }
            } catch (\Throwable) {
                // fallback 12h
            }
        } elseif (!empty($data['sessionHours'])) {
            $maxAge = min(12 * 3600, (int) floor(max(1, (float) $data['sessionHours']) * 3600));
        }

        $secure = ($this->isProd || $request->getUri()->getScheme() === 'https') ? '; Secure' : '';
        // Host-only (sin Domain=): completamente aislada de las sesiones de estudios en *.mistudio.style
        $attrs = 'Path=/; HttpOnly; SameSite=Lax; Max-Age=' . max(0, $maxAge) . $secure;

        if (!empty($data['token'])) {
            $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=%s; %s', SuperAdminAuthMiddleware::COOKIE_ACCESS, rawurlencode((string) $data['token']), $attrs));
        }
        if (!empty($data['refreshToken'])) {
            $response = $response->withAddedHeader('Set-Cookie', sprintf('%s=%s; %s', SuperAdminAuthMiddleware::COOKIE_REFRESH, rawurlencode((string) $data['refreshToken']), $attrs));
        }

        return $response;
    }

    private function errorJson(Response $response, int $status, string $code, string $message): Response
    {
        $response->getBody()->write((string) json_encode([
            'error' => [
                'code'    => $code,
                'message' => $message,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
