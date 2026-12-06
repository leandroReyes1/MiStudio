<?php

declare(strict_types=1);

namespace App\Repositories;

final class CallRepository extends Repository
{
    private const SELECT = 'SELECT cs.id, cs.tenant_id, cs.client_id, cs.caller_type, cs.status,
            cs.offer_sdp, cs.answer_sdp, cs.caller_candidates, cs.callee_candidates,
            cs.started_at, cs.ended_at, cs.created_at, cs.updated_at,
            c.name AS client_name, c.phone AS client_phone
        FROM call_sessions cs
        INNER JOIN clients c ON c.tenant_id = cs.tenant_id AND c.id = cs.client_id';

    /** Expira llamadas sin respuesta (>45s) o colgadas (>2h) y depura registros viejos (>7 días). */
    public function expireStale(int $tenantId): void
    {
        $this->run(
            "UPDATE call_sessions
             SET status = 'missed', ended_at = NOW()
             WHERE tenant_id = :tenant_id
               AND status = 'ringing'
               AND created_at < DATE_SUB(NOW(), INTERVAL 45 SECOND)",
            ['tenant_id' => $tenantId],
        );

        $this->run(
            "UPDATE call_sessions
             SET status = 'ended', ended_at = NOW()
             WHERE tenant_id = :tenant_id
               AND status = 'active'
               AND COALESCE(started_at, created_at) < DATE_SUB(NOW(), INTERVAL 2 HOUR)",
            ['tenant_id' => $tenantId],
        );

        $this->run(
            "DELETE FROM call_sessions
             WHERE tenant_id = :tenant_id
               AND status IN ('ended', 'rejected', 'missed')
               AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)",
            ['tenant_id' => $tenantId],
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            self::SELECT . ' WHERE cs.tenant_id = :tenant_id AND cs.id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findActiveForTenant(int $tenantId): ?array
    {
        $row = $this->fetchOne(
            self::SELECT . " WHERE cs.tenant_id = :tenant_id AND cs.status IN ('ringing', 'active') ORDER BY cs.id DESC LIMIT 1",
            ['tenant_id' => $tenantId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findActiveForClient(int $tenantId, int $clientId): ?array
    {
        $row = $this->fetchOne(
            self::SELECT . " WHERE cs.tenant_id = :tenant_id AND cs.client_id = :client_id AND cs.status IN ('ringing', 'active') ORDER BY cs.id DESC LIMIT 1",
            ['tenant_id' => $tenantId, 'client_id' => $clientId],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed> */
    public function create(int $tenantId, int $clientId, string $callerType, string $offerSdp): array
    {
        $id = $this->insertRow('call_sessions', $tenantId, [
            'client_id'         => $clientId,
            'caller_type'       => $callerType,
            'status'            => 'ringing',
            'offer_sdp'         => $offerSdp,
            'caller_candidates' => '[]',
            'callee_candidates' => '[]',
        ]);

        return $this->find($tenantId, $id) ?? [
            'id'                => $id,
            'client_id'         => $clientId,
            'caller_type'       => $callerType,
            'status'            => 'ringing',
            'offer_sdp'         => $offerSdp,
            'answer_sdp'        => null,
            'caller_candidates' => [],
            'callee_candidates' => [],
        ];
    }

    public function answer(int $tenantId, int $id, string $answerSdp): void
    {
        $this->run(
            "UPDATE call_sessions
             SET status = 'active', answer_sdp = :answer_sdp, started_at = NOW()
             WHERE tenant_id = :tenant_id AND id = :id AND status = 'ringing'",
            [
                'tenant_id'  => $tenantId,
                'id'         => $id,
                'answer_sdp' => $answerSdp,
            ],
        );
    }

    /** @param list<array<string, mixed>> $candidates */
    public function appendCandidates(int $tenantId, int $id, string $column, array $candidates): void
    {
        if (!in_array($column, ['caller_candidates', 'callee_candidates'], true) || $candidates === []) {
            return;
        }

        $row = $this->fetchOne(
            "SELECT {$column} FROM call_sessions WHERE tenant_id = :tenant_id AND id = :id LIMIT 1",
            ['tenant_id' => $tenantId, 'id' => $id],
        );
        if ($row === null) {
            return;
        }

        $existing = $this->decodeJsonList($row[$column] ?? null);
        foreach ($candidates as $cand) {
            if (count($existing) >= 60) {
                break;
            }
            $existing[] = $cand;
        }

        $encoded = (string) json_encode($existing, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->run(
            "UPDATE call_sessions SET {$column} = :payload WHERE tenant_id = :tenant_id AND id = :id",
            ['tenant_id' => $tenantId, 'id' => $id, 'payload' => $encoded],
        );
    }

    public function finish(int $tenantId, int $id, string $status): void
    {
        if (!in_array($status, ['ended', 'rejected', 'missed'], true)) {
            $status = 'ended';
        }

        $this->run(
            "UPDATE call_sessions
             SET status = :status, ended_at = COALESCE(ended_at, NOW())
             WHERE tenant_id = :tenant_id AND id = :id AND status IN ('ringing', 'active')",
            [
                'tenant_id' => $tenantId,
                'id'        => $id,
                'status'    => $status,
            ],
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['tenant_id'] = (int) $row['tenant_id'];
        $row['client_id'] = (int) $row['client_id'];
        $row['caller_candidates'] = $this->decodeJsonList($row['caller_candidates'] ?? null);
        $row['callee_candidates'] = $this->decodeJsonList($row['callee_candidates'] ?? null);

        return $row;
    }

    /** @return list<array<string, mixed>> */
    private function decodeJsonList(mixed $raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }
}
