<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CallRepository;
use App\Repositories\ClientRepository;
use App\Repositories\TenantRepository;

/** Señalización WebRTC para llamadas de voz bidireccionales dentro de la app (Cliente <-> Admin). */
final class CallService
{
    public function __construct(
        private readonly CallRepository $calls,
        private readonly ClientRepository $clients,
        private readonly TenantRepository $tenants,
        private readonly WebPushService $webPush,
    ) {
    }

    /**
     * Servidores ICE (STUN públicos + TURN opcional desde .env para producción 4G/5G).
     *
     * @return list<array<string, mixed>>
     */
    public function iceServers(): array
    {
        $servers = [
            ['urls' => ['stun:stun.l.google.com:19302', 'stun:stun1.l.google.com:19302']],
            ['urls' => ['stun:stun.cloudflare.com:3478']],
        ];

        $turnUrl = trim((string) ($_ENV['WEBRTC_TURN_URL'] ?? ''));
        if ($turnUrl !== '') {
            $turn = ['urls' => array_values(array_filter(array_map('trim', explode(',', $turnUrl))))];
            $user = trim((string) ($_ENV['WEBRTC_TURN_USERNAME'] ?? ''));
            $cred = trim((string) ($_ENV['WEBRTC_TURN_CREDENTIAL'] ?? ''));
            if ($user !== '') {
                $turn['username'] = $user;
            }
            if ($cred !== '') {
                $turn['credential'] = $cred;
            }
            $servers[] = $turn;
        }

        return $servers;
    }

    /** @return array<string, mixed> */
    public function pollForAdmin(int $tenantId, ?int $callId = null): array
    {
        $this->calls->expireStale($tenantId);

        $call = null;
        if ($callId !== null && $callId > 0) {
            $call = $this->calls->find($tenantId, $callId);
        }
        if ($call === null) {
            $call = $this->calls->findActiveForTenant($tenantId);
        }

        return [
            'call'        => $call,
            'ice_servers' => $this->iceServers(),
        ];
    }

    /** @return array<string, mixed> */
    public function pollForClient(int $tenantId, int $clientId, ?int $callId = null): array
    {
        $this->calls->expireStale($tenantId);

        $call = null;
        if ($callId !== null && $callId > 0) {
            $found = $this->calls->find($tenantId, $callId);
            if ($found !== null && (int) $found['client_id'] === $clientId) {
                $call = $found;
            }
        }
        if ($call === null) {
            $call = $this->calls->findActiveForClient($tenantId, $clientId);
        }

        return [
            'call'        => $call,
            'ice_servers' => $this->iceServers(),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function startFromClient(int $tenantId, int $clientId, array $input): array
    {
        $offer = $this->validateSdp($input, 'offer_sdp');
        $this->calls->expireStale($tenantId);

        $busy = $this->calls->findActiveForTenant($tenantId);
        if ($busy !== null) {
            throw new ConflictException(
                'El estudio está en otra llamada en este momento. Intenta de nuevo en unos segundos.',
                'CALL_BUSY',
            );
        }

        $call = $this->calls->create($tenantId, $clientId, 'client', $offer);
        $client = $this->clients->find($tenantId, $clientId);
        $clientName = trim((string) ($client['name'] ?? '')) ?: 'Cliente';

        $this->webPush->sendToAdmins(
            $tenantId,
            [
                'title'              => "Llamada entrante · {$clientName}",
                'body'               => 'Un cliente te está llamando desde MiStudio. Toca para contestar.',
                'icon'               => '/pwa-icon-192.png',
                'badge'              => '/pwa-icon-192.png',
                'tag'                => 'mistudio-call-' . $call['id'],
                'url'                => "/admin?open=chat&client_id={$clientId}",
                'callId'             => $call['id'],
                'requireInteraction' => true,
                'vibrate'            => [500, 200, 500, 200, 500, 200, 500],
            ],
            requireClientsPermission: true,
            urgency: 'high',
        );

        return [
            'call'        => $call,
            'ice_servers' => $this->iceServers(),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function startFromAdmin(int $tenantId, int $clientId, array $input): array
    {
        $this->clients->find($tenantId, $clientId)
            ?? throw new NotFoundException('El cliente no existe.');

        $offer = $this->validateSdp($input, 'offer_sdp');
        $this->calls->expireStale($tenantId);

        $busy = $this->calls->findActiveForTenant($tenantId);
        if ($busy !== null) {
            throw new ConflictException(
                'Ya hay una llamada en curso. Finalízala antes de iniciar otra.',
                'CALL_BUSY',
            );
        }

        $call = $this->calls->create($tenantId, $clientId, 'admin', $offer);
        $tenant = $this->tenants->findById($tenantId);
        $studioName = trim((string) ($tenant['name'] ?? '')) ?: 'Tu estudio';

        $this->webPush->sendToClient(
            $tenantId,
            $clientId,
            [
                'title'              => "Llamada entrante · {$studioName}",
                'body'               => "{$studioName} te está llamando. Toca para contestar.",
                'icon'               => '/pwa-icon-192.png',
                'badge'              => '/pwa-icon-192.png',
                'tag'                => 'mistudio-call-' . $call['id'],
                'url'                => '/?open=chat',
                'callId'             => $call['id'],
                'requireInteraction' => true,
                'vibrate'            => [500, 200, 500, 200, 500, 200, 500],
            ],
            urgency: 'high',
        );

        return [
            'call'        => $call,
            'ice_servers' => $this->iceServers(),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function answer(int $tenantId, int $callId, string $actorRole, ?int $clientId, array $input): array
    {
        $this->calls->expireStale($tenantId);
        $call = $this->requireAccessibleCall($tenantId, $callId, $actorRole, $clientId);

        if ($call['caller_type'] === $actorRole) {
            throw new ConflictException('No puedes contestar tu propia llamada.', 'INVALID_CALL_ACTION');
        }
        if ($call['status'] !== 'ringing') {
            throw new ConflictException('La llamada ya no está disponible para contestar.', 'CALL_NOT_RINGING');
        }

        $answerSdp = $this->validateSdp($input, 'answer_sdp');
        $this->calls->answer($tenantId, $callId, $answerSdp);

        return [
            'call'        => $this->calls->find($tenantId, $callId),
            'ice_servers' => $this->iceServers(),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function addIce(int $tenantId, int $callId, string $actorRole, ?int $clientId, array $input): array
    {
        $call = $this->requireAccessibleCall($tenantId, $callId, $actorRole, $clientId);
        if (!in_array($call['status'], ['ringing', 'active'], true)) {
            return ['ok' => true];
        }

        $batch = [];
        if (isset($input['candidates']) && is_array($input['candidates'])) {
            foreach ($input['candidates'] as $item) {
                $clean = $this->sanitizeCandidate($item);
                if ($clean !== null) {
                    $batch[] = $clean;
                }
            }
        } elseif (isset($input['candidate']) && is_array($input['candidate'])) {
            $clean = $this->sanitizeCandidate($input['candidate']);
            if ($clean !== null) {
                $batch[] = $clean;
            }
        }

        if ($batch !== []) {
            $column = $call['caller_type'] === $actorRole ? 'caller_candidates' : 'callee_candidates';
            $this->calls->appendCandidates($tenantId, $callId, $column, $batch);
        }

        return ['ok' => true];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function end(int $tenantId, int $callId, string $actorRole, ?int $clientId, array $input): array
    {
        $call = $this->requireAccessibleCall($tenantId, $callId, $actorRole, $clientId);
        $requested = is_string($input['reason'] ?? null) ? $input['reason'] : 'ended';

        $status = 'ended';
        if ($call['status'] === 'ringing') {
            if ($requested === 'rejected' && $call['caller_type'] !== $actorRole) {
                $status = 'rejected';
            } elseif ($requested === 'missed') {
                $status = 'missed';
            }
        }

        $this->calls->finish($tenantId, $callId, $status);

        return ['call' => $this->calls->find($tenantId, $callId)];
    }

    /** @return array<string, mixed> */
    private function requireAccessibleCall(int $tenantId, int $callId, string $actorRole, ?int $clientId): array
    {
        $call = $this->calls->find($tenantId, $callId)
            ?? throw new NotFoundException('La llamada no existe.');

        if ($actorRole === 'client' && (int) $call['client_id'] !== (int) $clientId) {
            throw new NotFoundException('La llamada no existe.');
        }

        return $call;
    }

    /** @param array<string, mixed> $input */
    private function validateSdp(array $input, string $field): string
    {
        $raw = $input[$field] ?? null;
        if (!is_string($raw)) {
            throw new ValidationException([$field => 'Señal SDP requerida.']);
        }
        $trimmed = trim($raw);
        $len = strlen($trimmed);
        if ($len < 10 || $len > 65000) {
            throw new ValidationException([$field => 'Señal SDP inválida.']);
        }

        // RFC 4566 / WebRTC (Chrome/Safari): toda línea SDP, incluida la última, debe terminar en CRLF (\r\n).
        $normalized = (string) preg_replace("/\r\n|\r|\n/", "\r\n", $trimmed);

        return $normalized . "\r\n";
    }

    /** @return array<string, mixed>|null */
    private function sanitizeCandidate(mixed $item): ?array
    {
        if (!is_array($item) || !is_string($item['candidate'] ?? null) || trim($item['candidate']) === '') {
            return null;
        }

        return [
            'candidate'     => substr($item['candidate'], 0, 1024),
            'sdpMid'        => isset($item['sdpMid']) ? substr((string) $item['sdpMid'], 0, 64) : null,
            'sdpMLineIndex' => isset($item['sdpMLineIndex']) && is_numeric($item['sdpMLineIndex']) ? (int) $item['sdpMLineIndex'] : null,
        ];
    }
}
