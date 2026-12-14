<?php

declare(strict_types=1);

namespace App\Repositories;

final class LoyaltyRepository extends Repository
{
    private const CARD_WRITABLE = [
        'service_id', 'title', 'stamps_required', 'reward_description',
        'max_redemptions', 'validation_mode', 'stamp_icon_type', 'stamp_icon_value', 'is_active',
    ];

    /** @return list<array<string, mixed>> */
    public function allCards(int $tenantId, bool $onlyActive = false): array
    {
        $sql = 'SELECT lc.*, s.name AS service_name, s.price AS service_price
                FROM loyalty_cards lc
                INNER JOIN services s ON s.tenant_id = lc.tenant_id AND s.id = lc.service_id
                WHERE lc.tenant_id = :tenant_id'
            . ($onlyActive ? ' AND lc.is_active = 1' : '')
            . ' ORDER BY lc.id DESC';

        return array_map($this->hydrateCard(...), $this->fetchAll($sql, ['tenant_id' => $tenantId]));
    }

    /** @return array<string, mixed>|null */
    public function findCard(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT lc.*, s.name AS service_name, s.price AS service_price
             FROM loyalty_cards lc
             INNER JOIN services s ON s.tenant_id = lc.tenant_id AND s.id = lc.service_id
             WHERE lc.tenant_id = :tenant_id AND lc.id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrateCard($row);
    }

    /** @return list<array<string, mixed>> */
    public function activeAutoCardsForService(int $tenantId, int $serviceId): array
    {
        $rows = $this->fetchAll(
            "SELECT lc.*, s.name AS service_name, s.price AS service_price
             FROM loyalty_cards lc
             INNER JOIN services s ON s.tenant_id = lc.tenant_id AND s.id = lc.service_id
             WHERE lc.tenant_id = :tenant_id AND lc.service_id = :service_id
               AND lc.is_active = 1 AND lc.validation_mode = 'auto'",
            ['tenant_id' => $tenantId, 'service_id' => $serviceId],
        );

        return array_map($this->hydrateCard(...), $rows);
    }

    /** @param array<string, mixed> $data */
    public function createCard(int $tenantId, array $data): int
    {
        return $this->insertRow('loyalty_cards', $tenantId, self::only($data, self::CARD_WRITABLE));
    }

    /** @param array<string, mixed> $data */
    public function updateCard(int $tenantId, int $id, array $data): void
    {
        $this->updateRow('loyalty_cards', $tenantId, $id, self::only($data, self::CARD_WRITABLE));
    }

    public function deleteCard(int $tenantId, int $id): bool
    {
        $this->run(
            'DELETE FROM client_loyalty_events WHERE tenant_id = :tenant_id AND loyalty_card_id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );
        $this->run(
            'DELETE FROM client_loyalty_progress WHERE tenant_id = :tenant_id AND loyalty_card_id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $this->deleteRow('loyalty_cards', $tenantId, $id) > 0;
    }

    /** @return array<string, mixed> */
    public function getOrCreateProgress(int $tenantId, int $cardId, int $clientId): array
    {
        $existing = $this->findProgress($tenantId, $cardId, $clientId);
        if ($existing !== null) {
            return $existing;
        }

        $token = 'MS-LOY-' . bin2hex(random_bytes(16));
        $this->run(
            'INSERT IGNORE INTO client_loyalty_progress (tenant_id, loyalty_card_id, client_id, qr_token)
             VALUES (:tenant_id, :card_id, :client_id, :qr_token)',
            [
                'tenant_id' => $tenantId,
                'card_id'   => $cardId,
                'client_id' => $clientId,
                'qr_token'  => $token,
            ],
        );

        return $this->findProgress($tenantId, $cardId, $clientId) ?? [
            'id'                => 0,
            'loyalty_card_id'   => $cardId,
            'client_id'         => $clientId,
            'qr_token'          => $token,
            'current_stamps'    => 0,
            'redemptions_count' => 0,
            'ready_to_redeem'   => false,
            'completed_at'      => null,
            'last_stamped_at'   => null,
        ];
    }

    /** @return array<string, mixed>|null */
    public function findProgress(int $tenantId, int $cardId, int $clientId): ?array
    {
        $row = $this->fetchOne(
            'SELECT * FROM client_loyalty_progress
             WHERE tenant_id = :tenant_id AND loyalty_card_id = :card_id AND client_id = :client_id LIMIT 1',
            ['tenant_id' => $tenantId, 'card_id' => $cardId, 'client_id' => $clientId],
        );

        return $row === null ? null : $this->hydrateProgress($row);
    }

    /** @return array<string, mixed>|null */
    public function findProgressByQr(int $tenantId, string $qrToken): ?array
    {
        $row = $this->fetchOne(
            'SELECT p.*, c.name AS client_name, c.phone AS client_phone
             FROM client_loyalty_progress p
             INNER JOIN clients c ON c.tenant_id = p.tenant_id AND c.id = p.client_id
             WHERE p.tenant_id = :tenant_id AND p.qr_token = :qr_token LIMIT 1',
            ['tenant_id' => $tenantId, 'qr_token' => trim($qrToken)],
        );

        return $row === null ? null : $this->hydrateProgress($row);
    }

    public function updateProgress(
        int $tenantId,
        int $progressId,
        int $currentStamps,
        int $redemptionsCount,
        bool $readyToRedeem,
        ?string $completedAt,
        ?string $lastStampedAt,
    ): void {
        $this->run(
            'UPDATE client_loyalty_progress
             SET current_stamps = :current_stamps,
                 redemptions_count = :redemptions_count,
                 ready_to_redeem = :ready_to_redeem,
                 completed_at = :completed_at,
                 last_stamped_at = :last_stamped_at
             WHERE tenant_id = :tenant_id AND id = :id',
            [
                'current_stamps'    => $currentStamps,
                'redemptions_count' => $redemptionsCount,
                'ready_to_redeem'   => $readyToRedeem ? 1 : 0,
                'completed_at'      => $completedAt,
                'last_stamped_at'   => $lastStampedAt,
                'tenant_id'         => $tenantId,
                'id'                => $progressId,
            ],
        );
    }

    public function hasAutoEventForAppointment(int $tenantId, int $cardId, int $appointmentId): bool
    {
        return $this->fetchOne(
            'SELECT id FROM client_loyalty_events
             WHERE tenant_id = :tenant_id AND loyalty_card_id = :card_id AND appointment_id = :appt_id LIMIT 1',
            ['tenant_id' => $tenantId, 'card_id' => $cardId, 'appt_id' => $appointmentId],
        ) !== null;
    }

    public function recordEvent(
        int $tenantId,
        int $progressId,
        int $cardId,
        int $clientId,
        string $eventType,
        string $source,
        int $cycleNumber,
        ?int $appointmentId = null,
        ?string $notes = null,
    ): void {
        $this->run(
            'INSERT IGNORE INTO client_loyalty_events
                (tenant_id, progress_id, loyalty_card_id, client_id, event_type, source, appointment_id, cycle_number, notes)
             VALUES
                (:tenant_id, :progress_id, :card_id, :client_id, :event_type, :source, :appointment_id, :cycle_number, :notes)',
            [
                'tenant_id'      => $tenantId,
                'progress_id'    => $progressId,
                'card_id'        => $cardId,
                'client_id'      => $clientId,
                'event_type'     => $eventType,
                'source'         => $source,
                'appointment_id' => $appointmentId,
                'cycle_number'   => $cycleNumber,
                'notes'          => $notes,
            ],
        );
    }

    /** @return list<array<string, mixed>> */
    public function stampHistoryForCycle(int $tenantId, int $progressId, int $cycleNumber): array
    {
        return $this->fetchAll(
            "SELECT id, source, appointment_id, notes, created_at
             FROM client_loyalty_events
             WHERE tenant_id = :tenant_id AND progress_id = :progress_id
               AND event_type = 'stamp' AND cycle_number = :cycle_number
             ORDER BY id ASC",
            [
                'tenant_id'    => $tenantId,
                'progress_id'  => $progressId,
                'cycle_number' => $cycleNumber,
            ],
        );
    }

    /** Segundos transcurridos desde el último sello registrado en esta tarjeta para evitar duplicados por doble clic. */
    public function secondsSinceLastStamp(int $tenantId, int $progressId): ?int
    {
        $row = $this->fetchOne(
            "SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS secs
             FROM client_loyalty_events
             WHERE tenant_id = :tenant_id AND progress_id = :progress_id AND event_type = 'stamp'
             ORDER BY id DESC LIMIT 1",
            ['tenant_id' => $tenantId, 'progress_id' => $progressId],
        );

        return ($row !== null && $row['secs'] !== null) ? max(0, (int) $row['secs']) : null;
    }

    /**
     * Resumen de tarjetas de lealtad del cliente para su expediente en Admin.
     *
     * @param int|list<int> $clientIds
     * @return list<array<string, mixed>>
     */
    public function progressSummaryForClient(int $tenantId, int|array $clientIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($clientIds) ? $clientIds : [$clientIds]))));
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = ['tenant_id' => $tenantId];
        foreach ($ids as $i => $cid) {
            $k = "cid_{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = $cid;
        }
        $in = implode(', ', $placeholders);

        $rows = $this->fetchAll(
            "SELECT p.id AS progress_id, p.loyalty_card_id, p.current_stamps, p.redemptions_count,
                    p.ready_to_redeem, p.completed_at, p.last_stamped_at,
                    lc.title, lc.stamps_required, lc.reward_description, lc.validation_mode, lc.is_active,
                    COALESCE(s.name, 'Servicio') AS service_name
             FROM client_loyalty_progress p
             INNER JOIN loyalty_cards lc ON lc.tenant_id = p.tenant_id AND lc.id = p.loyalty_card_id
             LEFT JOIN services s ON s.tenant_id = lc.tenant_id AND s.id = lc.service_id
             WHERE p.tenant_id = :tenant_id AND p.client_id IN ({$in})
             ORDER BY p.ready_to_redeem DESC, p.updated_at DESC",
            $params,
        );

        return array_map(static fn (array $r): array => [
            'loyalty_card_id'    => (int) $r['loyalty_card_id'],
            'title'              => (string) $r['title'],
            'service_name'       => (string) $r['service_name'],
            'stamps_required'    => (int) $r['stamps_required'],
            'current_stamps'     => (int) $r['current_stamps'],
            'redemptions_count'  => (int) $r['redemptions_count'],
            'ready_to_redeem'    => (bool) $r['ready_to_redeem'],
            'reward_description' => (string) $r['reward_description'],
            'validation_mode'    => (string) $r['validation_mode'],
            'last_stamped_at'    => $r['last_stamped_at'],
        ], $rows);
    }

    /**
     * Historial completo de sellos y canjes de un cliente para su expediente.
     *
     * @param int|list<int> $clientIds
     * @return list<array<string, mixed>>
     */
    public function eventsForClient(int $tenantId, int|array $clientIds, int $limit = 50): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($clientIds) ? $clientIds : [$clientIds]))));
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = ['tenant_id' => $tenantId, 'limit' => $limit];
        foreach ($ids as $i => $cid) {
            $k = "cid_{$i}";
            $placeholders[] = ":{$k}";
            $params[$k] = $cid;
        }
        $in = implode(', ', $placeholders);

        return $this->fetchAll(
            "SELECT e.id, e.event_type, e.source, e.cycle_number, e.notes, e.created_at,
                    lc.title AS card_title, COALESCE(s.name, 'Servicio') AS service_name
             FROM client_loyalty_events e
             INNER JOIN loyalty_cards lc ON lc.tenant_id = e.tenant_id AND lc.id = e.loyalty_card_id
             LEFT JOIN services s ON s.tenant_id = lc.tenant_id AND s.id = lc.service_id
             WHERE e.tenant_id = :tenant_id AND e.client_id IN ({$in})
             ORDER BY e.id DESC LIMIT :limit",
            $params,
        );
    }

    /** Citas completadas de un cliente aún no selladas en tarjetas automáticas. @return list<array<string, mixed>> */
    public function completedAppointmentsForClient(int $tenantId, int $clientId): array
    {
        return $this->fetchAll(
            "SELECT id, client_id, service_id, appointment_date, start_time
             FROM appointments
             WHERE tenant_id = :tenant_id AND client_id = :client_id AND status = 'completed'
             ORDER BY appointment_date ASC, start_time ASC",
            ['tenant_id' => $tenantId, 'client_id' => $clientId],
        );
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydrateCard(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['service_id'] = (int) $row['service_id'];
        $row['stamps_required'] = (int) $row['stamps_required'];
        $row['max_redemptions'] = $row['max_redemptions'] !== null ? (int) $row['max_redemptions'] : null;
        $row['is_active'] = (bool) $row['is_active'];
        $row['service_price'] = isset($row['service_price']) ? (float) $row['service_price'] : null;

        return $row;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function hydrateProgress(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['loyalty_card_id'] = (int) $row['loyalty_card_id'];
        $row['client_id'] = (int) $row['client_id'];
        $row['current_stamps'] = (int) $row['current_stamps'];
        $row['redemptions_count'] = (int) $row['redemptions_count'];
        $row['ready_to_redeem'] = (bool) $row['ready_to_redeem'];

        return $row;
    }
}
