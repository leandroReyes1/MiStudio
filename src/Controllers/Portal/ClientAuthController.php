<?php

declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\Controller;
use App\Exceptions\AppException;
use App\Services\CallService;
use App\Services\ChatService;
use App\Services\ClientAddressService;
use App\Services\ClientAuthService;
use App\Services\NotificationService;
use App\Services\OrderService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Sesiones opcionales de clientes (cookie HttpOnly JWT), "Mis citas", "Mis compras" y notificaciones.
 */
final class ClientAuthController extends Controller
{
    private const SESSION_COOKIE = 'mistudio_client_session';
    private const COOKIE = 'citas_client_token';
    private const MAX_AGE = 30 * 24 * 3600;

    public function __construct(
        private readonly ClientAuthService $auth,
        private readonly NotificationService $notifications,
        private readonly OrderService $orders,
        private readonly ClientAddressService $addresses,
        private readonly ChatService $chat,
        private readonly CallService $calls,
    ) {
    }

    /** GET /api/public/me */
    public function me(Request $request, Response $response): Response
    {
        $client = $this->currentClient($request);
        $retouchServiceIds = $client !== null
            ? $this->auth->retouchServiceIds($this->tenantId($request), (int) $client['id'])
            : [];

        return $this->json($response, [
            'client'              => $client,
            'retouch_service_ids' => $retouchServiceIds,
        ]);
    }

    /** GET /api/public/me/studios · Lista de estudios donde el cliente ya tiene vínculo */
    public function studios(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);

        return $this->json($response, $this->auth->studios($this->tenantId($request), (int) $client['id']));
    }

    /** PUT /api/public/me */
    public function updateProfile(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);
        $updated = $this->auth->updateProfile($this->tenantId($request), (int) $client['id'], $this->input($request));

        return $this->json($response, ['client' => $updated]);
    }

    /** POST /api/public/me/avatar */
    public function uploadAvatar(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);
        $files = $request->getUploadedFiles();
        $file = $files['file'] ?? $files['avatar'] ?? null;
        $updated = $this->auth->uploadAvatar($this->tenantId($request), (int) $client['id'], $file);

        return $this->json($response, ['client' => $updated]);
    }

    /** DELETE /api/public/me/avatar */
    public function deleteAvatar(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);
        $updated = $this->auth->deleteAvatar($this->tenantId($request), (int) $client['id']);

        return $this->json($response, ['client' => $updated]);
    }

    /** POST /api/public/auth/register */
    public function register(Request $request, Response $response): Response
    {
        $result = $this->auth->register($this->tenantId($request), $this->input($request));

        return $this->withTokenCookie(
            $this->json($response, ['client' => $result['client']], 201),
            $result['token'],
            $request,
        );
    }

    /** POST /api/public/auth/login */
    public function login(Request $request, Response $response): Response
    {
        $result = $this->auth->login($this->tenantId($request), $this->input($request));

        return $this->withTokenCookie(
            $this->json($response, ['client' => $result['client']]),
            $result['token'],
            $request,
        );
    }

    /** POST /api/public/auth/google */
    public function google(Request $request, Response $response): Response
    {
        $result = $this->auth->loginWithGoogle($this->tenantId($request), $this->input($request));
        if (!empty($result['needs_phone'])) {
            return $this->json($response, $result);
        }

        return $this->withTokenCookie(
            $this->json($response, ['client' => $result['client']]),
            (string) $result['token'],
            $request,
        );
    }

    /** POST /api/public/auth/logout */
    public function logout(Request $request, Response $response): Response
    {
        return $this->clearTokenCookie($this->json($response, ['ok' => true]), $request);
    }

    /** POST /api/public/auth/forgot-password */
    public function forgotPassword(Request $request, Response $response): Response
    {
        return $this->json($response, $this->auth->requestPasswordReset($this->tenantId($request), $this->input($request)));
    }

    /** POST /api/public/auth/reset-password */
    public function resetPassword(Request $request, Response $response): Response
    {
        $result = $this->auth->resetPassword($this->tenantId($request), $this->input($request));

        return $this->withTokenCookie(
            $this->json($response, ['client' => $result['client']]),
            $result['token'],
            $request,
        );
    }

    /** GET /api/public/me/appointments */
    public function appointments(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);

        return $this->json($response, $this->auth->appointments($this->tenantId($request), (int) $client['id']));
    }

    /** PATCH /api/public/me/appointments/{id}/cancel
     *  @param array<string, string> $args */
    public function cancelAppointment(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->auth->cancelAppointment($this->tenantId($request), (int) $client['id'], $this->routeId($args)),
        );
    }

    /** PATCH /api/public/me/appointments/{id}/reschedule
     *  @param array<string, string> $args */
    public function rescheduleAppointment(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->auth->rescheduleAppointment(
                $this->tenantId($request),
                (int) $client['id'],
                $this->routeId($args),
                $this->input($request),
            ),
        );
    }

    /** GET /api/public/me/orders */
    public function orders(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);

        return $this->json($response, $this->orders->listForClient($this->tenantId($request), (int) $client['id']));
    }

    /** PATCH /api/public/me/orders/{id}/cancel
     *  @param array<string, string> $args */
    public function cancelOrder(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->orders->cancelForClient($this->tenantId($request), (int) $client['id'], $this->routeId($args)),
        );
    }

    /** GET /api/public/me/addresses */
    public function addresses(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);
        $gid = isset($client['global_user_id']) ? (int) $client['global_user_id'] : null;

        return $this->json($response, $this->addresses->list($this->tenantId($request), (int) $client['id'], $gid));
    }

    /** POST /api/public/me/addresses */
    public function storeAddress(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);
        $gid = isset($client['global_user_id']) ? (int) $client['global_user_id'] : null;

        $saved = $this->addresses->create($this->tenantId($request), (int) $client['id'], $gid, $this->input($request));

        return $this->json($response, [
            'address'   => $saved,
            'addresses' => $this->addresses->list($this->tenantId($request), (int) $client['id'], $gid),
        ], 201);
    }

    /** PATCH /api/public/me/addresses/{id}/default
     *  @param array<string, string> $args */
    public function setDefaultAddress(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);
        $gid = isset($client['global_user_id']) ? (int) $client['global_user_id'] : null;

        return $this->json(
            $response,
            ['addresses' => $this->addresses->setDefault($this->tenantId($request), (int) $client['id'], $gid, $this->routeId($args))],
        );
    }

    /** DELETE /api/public/me/addresses/{id}
     *  @param array<string, string> $args */
    public function deleteAddress(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);
        $gid = isset($client['global_user_id']) ? (int) $client['global_user_id'] : null;

        return $this->json(
            $response,
            ['addresses' => $this->addresses->delete($this->tenantId($request), (int) $client['id'], $gid, $this->routeId($args))],
        );
    }

    /** GET /api/public/me/chat */
    public function chat(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);
        $markRead = ($request->getQueryParams()['mark_read'] ?? '1') !== '0';

        return $this->json(
            $response,
            $this->chat->getClientThread($this->tenantId($request), (int) $client['id'], $markRead),
        );
    }

    /** POST /api/public/me/chat */
    public function sendChat(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->chat->sendFromClient($this->tenantId($request), (int) $client['id'], $this->input($request)),
            201,
        );
    }

    /** GET /api/public/me/calls/poll?call_id= */
    public function pollCall(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);
        $rawId = $request->getQueryParams()['call_id'] ?? null;
        $callId = is_numeric($rawId) ? (int) $rawId : null;

        return $this->json(
            $response,
            $this->calls->pollForClient($this->tenantId($request), (int) $client['id'], $callId),
        );
    }

    /** POST /api/public/me/calls */
    public function startCall(Request $request, Response $response): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->calls->startFromClient($this->tenantId($request), (int) $client['id'], $this->input($request)),
            201,
        );
    }

    /** POST /api/public/me/calls/{id}/answer
     *  @param array<string, string> $args */
    public function answerCall(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->calls->answer($this->tenantId($request), $this->routeId($args), 'client', (int) $client['id'], $this->input($request)),
        );
    }

    /** POST /api/public/me/calls/{id}/ice
     *  @param array<string, string> $args */
    public function addCallIce(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->calls->addIce($this->tenantId($request), $this->routeId($args), 'client', (int) $client['id'], $this->input($request)),
        );
    }

    /** POST /api/public/me/calls/{id}/end
     *  @param array<string, string> $args */
    public function endCall(Request $request, Response $response, array $args): Response
    {
        $client = $this->requireClient($request);

        return $this->json(
            $response,
            $this->calls->end($this->tenantId($request), $this->routeId($args), 'client', (int) $client['id'], $this->input($request)),
        );
    }

    /** POST /api/public/notifications/poll */
    public function pollNotifications(Request $request, Response $response): Response
    {
        $client = $this->currentClient($request);
        $input = $this->input($request);
        $tokens = is_array($input['tracking_tokens'] ?? null) ? $input['tracking_tokens'] : [];

        return $this->json(
            $response,
            $this->notifications->poll(
                $this->tenantId($request),
                $client !== null ? (int) $client['id'] : null,
                $tokens,
            ),
        );
    }

    /** POST /api/public/notifications/read */
    public function readNotifications(Request $request, Response $response): Response
    {
        $client = $this->currentClient($request);
        $input = $this->input($request);
        $tokens = is_array($input['tracking_tokens'] ?? null) ? $input['tracking_tokens'] : [];
        $ids = is_array($input['ids'] ?? null) ? $input['ids'] : [];

        $this->notifications->markRead(
            $this->tenantId($request),
            $client !== null ? (int) $client['id'] : null,
            $tokens,
            $ids,
        );

        return $this->json($response, ['ok' => true]);
    }

    /** @return array<string, mixed>|null */
    private function currentClient(Request $request): ?array
    {
        $cookies = $request->getCookieParams();
        $tenantId = $this->tenantId($request);

        foreach ([self::SESSION_COOKIE, self::COOKIE] as $cookieName) {
            $token = $cookies[$cookieName] ?? null;
            if (is_string($token) && trim($token) !== '') {
                $client = $this->auth->fromToken($tenantId, trim($token));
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
        $client = $this->currentClient($request);
        if ($client === null) {
            throw new AppException('Inicia sesión para consultar tus citas.', 401, 'UNAUTHENTICATED');
        }

        return $client;
    }

    private function withTokenCookie(Response $response, string $token, Request $request): Response
    {
        $secure = $request->getUri()->getScheme() === 'https' ? '; Secure' : '';
        $domain = $this->cookieDomainAttr($request);
        $cookie = sprintf('%s=%s; Path=/; Max-Age=%d%s; HttpOnly; SameSite=Lax%s', self::COOKIE, rawurlencode($token), self::MAX_AGE, $domain, $secure);

        return $response->withAddedHeader('Set-Cookie', $cookie);
    }

    private function clearTokenCookie(Response $response, Request $request): Response
    {
        $secure = $request->getUri()->getScheme() === 'https' ? '; Secure' : '';
        $expired = 'Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        $domain = $this->cookieDomainAttr($request);

        foreach ([self::SESSION_COOKIE, self::COOKIE] as $cookieName) {
            $response = $response->withAddedHeader(
                'Set-Cookie',
                sprintf('%s=; Path=/; %s; HttpOnly; SameSite=Lax%s', $cookieName, $expired, $secure),
            );
            if ($domain !== '') {
                $response = $response->withAddedHeader(
                    'Set-Cookie',
                    sprintf('%s=; Path=/; %s%s; HttpOnly; SameSite=Lax%s', $cookieName, $expired, $domain, $secure),
                );
            }
        }

        return $response;
    }

    /** Comparte la cookie entre subdominios cuando el host pertenece a TENANT_BASE_DOMAIN. */
    private function cookieDomainAttr(Request $request): string
    {
        $base = strtolower(ltrim((string) ($_ENV['TENANT_BASE_DOMAIN'] ?? ''), '.'));
        $host = strtolower($request->getUri()->getHost());
        if ($base !== '' && str_contains($base, '.') && ($host === $base || str_ends_with($host, '.' . $base))) {
            return '; Domain=.' . $base;
        }

        return '';
    }
}
