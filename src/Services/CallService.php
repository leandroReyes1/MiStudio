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
        if ($call !== null && ($call['status'] ?? '') === 'ringing') {
            $this->maybeSendRingBurst($tenantId, $call);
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
        if ($call !== null && ($call['status'] ?? '') === 'ringing') {
            $this->maybeSendRingBurst($tenantId, $call);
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
        $this->sendIncomingCallPush($tenantId, $call, forceInitial: true);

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
        $this->sendIncomingCallPush($tenantId, $call, forceInitial: true);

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
        $this->clearRingBurstState($callId);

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
        $this->clearRingBurstState($callId);

        return ['call' => $this->calls->find($tenantId, $callId)];
    }

    /**
     * Ráfagas Web Push de alta prioridad mientras la llamada sigue en `ringing`:
     * reenvía cada 6 segundos (máximo 4 repeticiones / 24s) con el mismo tag
     * para simular un timbre real en el sistema operativo con la app cerrada.
     *
     * @param array<string, mixed> $call
     */
    private function maybeSendRingBurst(int $tenantId, array $call): void
    {
        $callId = (int) ($call['id'] ?? 0);
        if ($callId <= 0 || ($call['status'] ?? '') !== 'ringing') {
            return;
        }

        $file = $this->burstStatePath($callId);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return;
        }

        $shouldSend = false;
        try {
            if (flock($fp, LOCK_EX)) {
                $raw = stream_get_contents($fp);
                $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
                $count = is_array($state) ? (int) ($state['count'] ?? 0) : 0;
                $lastSent = is_array($state) ? (int) ($state['last_sent_at'] ?? 0) : 0;
                $startedAt = is_array($state) ? (int) ($state['started_at'] ?? time()) : time();
                $now = time();

                // Máximo 4 ráfagas en ventana de 24s (0s, 6s, 12s, 18s)
                if ($count < 4 && ($now - $lastSent) >= 6 && ($now - $startedAt) <= 26) {
                    $shouldSend = true;
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, (string) json_encode([
                        'count'        => $count + 1,
                        'last_sent_at' => $now,
                        'started_at'   => $startedAt,
                    ]));
                }
                flock($fp, LOCK_UN);
            }
        } finally {
            fclose($fp);
        }

        if ($shouldSend) {
            $this->sendIncomingCallPush($tenantId, $call, forceInitial: false);
        }
    }

    /** @param array<string, mixed> $call */
    private function sendIncomingCallPush(int $tenantId, array $call, bool $forceInitial): void
    {
        $callId = (int) ($call['id'] ?? 0);
        $clientId = (int) ($call['client_id'] ?? 0);
        $callerType = (string) ($call['caller_type'] ?? '');
        if ($callId <= 0) {
            return;
        }

        if ($forceInitial) {
            $file = $this->burstStatePath($callId);
            $dir = dirname($file);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $now = time();
            @file_put_contents($file, (string) json_encode([
                'count'        => 1,
                'last_sent_at' => $now,
                'started_at'   => $now,
            ]), LOCK_EX);
        }

        $actions = [
            ['action' => 'answer', 'title' => 'Contestar'],
            ['action' => 'decline', 'title' => 'Rechazar'],
        ];
        $vibrate = [800, 300, 800, 300, 800, 300, 800];

        if ($callerType === 'client') {
            $client = $this->clients->find($tenantId, $clientId);
            $clientName = trim((string) ($client['name'] ?? '')) ?: 'Cliente';

            $this->webPush->sendToAdmins(
                $tenantId,
                [
                    'type'               => 'incoming_call',
                    'role'               => 'admin',
                    'title'              => "Llamada entrante · {$clientName}",
                    'body'               => 'Un cliente te está llamando desde MiStudio. Toca para contestar.',
                    'icon'               => '/pwa-icon-192.png',
                    'badge'              => '/pwa-icon-192.png',
                    'tag'                => 'mistudio-incoming-call',
                    'renotify'           => true,
                    'requireInteraction' => true,
                    'vibrate'            => $vibrate,
                    'actions'            => $actions,
                    'callId'             => $callId,
                    'url'                => "/admin?incoming_call_id={$callId}&auto_answer=1",
                    'declineUrl'         => "/api/admin/calls/{$callId}/end",
                ],
                requireClientsPermission: true,
                urgency: 'high',
                ttl: 30,
            );

            return;
        }

        $tenant = $this->tenants->findById($tenantId);
        $studioName = trim((string) ($tenant['name'] ?? '')) ?: 'Tu estudio';

        $this->webPush->sendToClient(
            $tenantId,
            $clientId,
            [
                'type'               => 'incoming_call',
                'role'               => 'client',
                'title'              => "Llamada entrante · {$studioName}",
                'body'               => "{$studioName} te está llamando. Toca para contestar.",
                'icon'               => '/pwa-icon-192.png',
                'badge'              => '/pwa-icon-192.png',
                'tag'                => 'mistudio-incoming-call',
                'renotify'           => true,
                'requireInteraction' => true,
                'vibrate'            => $vibrate,
                'actions'            => $actions,
                'callId'             => $callId,
                'url'                => "/?incoming_call_id={$callId}&auto_answer=1",
                'declineUrl'         => "/api/public/me/calls/{$callId}/end",
            ],
            urgency: 'high',
            ttl: 30,
        );
    }

    private function burstStatePath(int $callId): string
    {
        return dirname(__DIR__, 2) . "/var/cache/call_bursts/call_{$callId}.json";
    }

    private function clearRingBurstState(int $callId): void
    {
        $path = $this->burstStatePath($callId);
        if (is_file($path)) {
            @unlink($path);
        }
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
