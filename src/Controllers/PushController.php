<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\AppException;
use App\Repositories\PushSubscriptionRepository;
use App\Repositories\StaffRepository;
use App\Repositories\TenantRepository;
use App\Services\ClientAuthService;
use App\Services\IdAuthClient;
use App\Services\WebPushService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Endpoints Web Push (VAPID):
 *  - GET  /api/push/vapid-public-key
 *  - POST /api/push/subscribe     (soporta Admin/Staff y Cliente del portal)
 *  - POST /api/push/unsubscribe
 */
final class PushController extends Controller
{
    private const CLIENT_COOKIE = 'citas_client_token';

    public function __construct(
        private readonly WebPushService $webPush,
        private readonly PushSubscriptionRepository $subs,
        private readonly ClientAuthService $clientAuth,
        private readonly IdAuthClient $idAuth,
        private readonly StaffRepository $staff,
        private readonly TenantRepository $tenants,
    ) {
    }

    /** GET /api/push/vapid-public-key */
    public function vapidPublicKey(Request $request, Response $response): Response
    {
        return $this->json($response, [
            'enabled'    => $this->webPush->isConfigured(),
            'public_key' => $this->webPush->publicKey(),
        ]);
    }

    /** POST /api/push/subscribe (y /api/admin/push/subscribe) */
    public function subscribe(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $input = $this->input($request);

        $sub = is_array($input['subscription'] ?? null) ? $input['subscription'] : $input;
        $keys = is_array($sub['keys'] ?? null) ? $sub['keys'] : [];

        $endpoint = trim((string) ($sub['endpoint'] ?? ''));
        $p256dh = trim((string) ($keys['p256dh'] ?? $input['p256dh'] ?? ''));
        $auth = trim((string) ($keys['auth'] ?? $input['auth'] ?? ''));

        if ($endpoint === '' || !str_starts_with($endpoint, 'https://') || $p256dh === '' || $auth === '') {
            throw new AppException('Suscripción push incompleta o inválida.', 422, 'INVALID_PUSH_SUBSCRIPTION');
        }

        $context = strtolower(trim((string) ($input['context'] ?? $input['role'] ?? '')));
        $userAgent = $request->getHeaderLine('User-Agent') ?: null;

        // 1) Si vino autenticado por OwnerAuthMiddleware o solicitó contexto admin
        $authRole = (string) ($request->getAttribute('auth_role') ?? '');
        $authUser = $request->getAttribute('auth_user');
        $authStaffId = $request->getAttribute('auth_staff_id');

        if ($authRole !== '' && is_array($authUser)) {
            $userType = $authRole === 'staff' ? 'staff' : 'admin';
            $this->subs->upsert($tenantId, [
                'user_type'  => $userType,
                'user_id'    => (string) ($authUser['id'] ?? $authUser['sub'] ?? ''),
                'staff_id'   => $userType === 'staff' && is_numeric($authStaffId) ? (int) $authStaffId : null,
                'client_id'  => null,
                'endpoint'   => $endpoint,
                'p256dh'     => $p256dh,
                'auth'       => $auth,
                'user_agent' => $userAgent,
            ]);

            return $this->json($response, ['subscribed' => true, 'user_type' => $userType]);
        }

        if ($context === 'admin' || $context === 'staff') {
            $resolved = $this->resolveAdminFromCookies($request, $tenantId);
            if ($resolved === null) {
                throw new AppException('Debes iniciar sesión como administrador o personal para activar alertas.', 401, 'UNAUTHORIZED');
            }
            $this->subs->upsert($tenantId, [
                'user_type'  => $resolved['user_type'],
                'user_id'    => $resolved['user_id'],
                'staff_id'   => $resolved['staff_id'],
                'client_id'  => null,
                'endpoint'   => $endpoint,
                'p256dh'     => $p256dh,
                'auth'       => $auth,
                'user_agent' => $userAgent,
            ]);

            return $this->json($response, ['subscribed' => true, 'user_type' => $resolved['user_type']]);
        }

        // 2) Cliente del portal público
        $client = $this->resolveClientFromRequest($request, $tenantId);
        if ($client !== null) {
            $this->subs->upsert($tenantId, [
                'user_type'  => 'client',
                'user_id'    => null,
                'staff_id'   => null,
                'client_id'  => (int) $client['id'],
                'endpoint'   => $endpoint,
                'p256dh'     => $p256dh,
                'auth'       => $auth,
                'user_agent' => $userAgent,
            ]);

            return $this->json($response, ['subscribed' => true, 'user_type' => 'client']);
        }

        // Fallback: si no especificó contexto pero tiene sesión admin activa
        $resolved = $this->resolveAdminFromCookies($request, $tenantId);
        if ($resolved !== null) {
            $this->subs->upsert($tenantId, [
                'user_type'  => $resolved['user_type'],
                'user_id'    => $resolved['user_id'],
                'staff_id'   => $resolved['staff_id'],
                'client_id'  => null,
                'endpoint'   => $endpoint,
                'p256dh'     => $p256dh,
                'auth'       => $auth,
                'user_agent' => $userAgent,
            ]);

            return $this->json($response, ['subscribed' => true, 'user_type' => $resolved['user_type']]);
        }

        throw new AppException('Inicia sesión para activar las notificaciones en segundo plano.', 401, 'UNAUTHORIZED');
    }

    /** POST /api/push/unsubscribe */
    public function unsubscribe(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);
        $input = $this->input($request);
        $endpoint = trim((string) ($input['endpoint'] ?? ''));

        if ($endpoint !== '') {
            $this->subs->deleteByEndpoint($tenantId, $endpoint);
        }

        return $this->json($response, ['unsubscribed' => true]);
    }

    /** @return array<string, mixed>|null */
    private function resolveClientFromRequest(Request $request, int $tenantId): ?array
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

        $auth = $request->getHeaderLine('Authorization');
        if (preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
            return $this->clientAuth->fromToken($tenantId, $m[1]);
        }

        return null;
    }

    /** @return array{user_type: string, user_id: string, staff_id: ?int}|null */
    private function resolveAdminFromCookies(Request $request, int $tenantId): ?array
    {
        if (!$this->idAuth->isConfigured()) {
            return ['user_type' => 'admin', 'user_id' => 'local-dev', 'staff_id' => null];
        }

        $cookies = $request->getCookieParams();
        $token = is_string($cookies['session'] ?? null) ? trim($cookies['session']) : '';
        if ($token === '') {
            $auth = $request->getHeaderLine('Authorization');
            if (preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
                $token = $m[1];
            }
        }
        if ($token === '') {
            return null;
        }

        $verified = $this->idAuth->verify($token);
        if (!$verified['ok'] || !is_array($verified['data']['user'] ?? null)) {
            return null;
        }

        $user = $verified['data']['user'];
        $uid = (string) ($user['id'] ?? $user['sub'] ?? '');
        $tenant = $this->tenants->findById($tenantId);
        if ($tenant !== null && $uid !== '' && (string) ($tenant['external_owner_id'] ?? '') === $uid) {
            return ['user_type' => 'admin', 'user_id' => $uid, 'staff_id' => null];
        }

        if ($uid !== '') {
            $staffMember = $this->staff->findByAuthUser($tenantId, $uid);
            if ($staffMember !== null && !empty($staffMember['is_active'])) {
                return ['user_type' => 'staff', 'user_id' => $uid, 'staff_id' => (int) $staffMember['id']];
            }
        }

        $role = strtolower((string) ($user['role'] ?? ''));
        if (in_array($role, ['admin', 'owner', 'studio_owner', 'superadmin'], true)) {
            return ['user_type' => 'admin', 'user_id' => $uid, 'staff_id' => null];
        }

        return null;
    }
}
