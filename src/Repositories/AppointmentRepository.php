<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\Time;
use DateTimeImmutable;

final class AppointmentRepository extends Repository
{
    private const WRITABLE = [
        'client_id', 'staff_id', 'service_id', 'client_membership_id', 'is_retouch', 'appointment_date', 'start_time', 'end_time',
        'buffer_minutes', 'total_price', 'status', 'client_notes', 'client_email',
        'payment_status', 'payment_method', 'deposit_amount', 'payment_due_at', 'mp_payment_id',
    ];

    /** Los JOIN usan las llaves compuestas: imposible mezclar datos de otro tenant. */
    private const SELECT = "SELECT a.id, a.client_id, a.staff_id, a.service_id, a.client_membership_id, a.is_retouch, a.appointment_date,
            a.start_time, a.end_time, a.buffer_minutes, a.total_price, a.status, a.client_notes,
            a.client_email, a.payment_status, a.payment_method, a.deposit_amount, a.payment_due_at, a.mp_payment_id,
            a.created_at, a.updated_at,
            c.name AS client_name, c.phone AS client_phone, c.avatar_url AS client_avatar_url, c.technical_notes AS client_technical_notes,
            c.no_show_count AS client_no_show_count,
            EXISTS(SELECT 1 FROM client_memberships cmem
              WHERE cmem.tenant_id = a.tenant_id AND cmem.client_id = a.client_id
                AND cmem.status = 'active' AND cmem.payment_status = 'paid'
                AND cmem.expires_at >= NOW() AND cmem.sessions_used < cmem.sessions_total) AS has_active_membership,
            s.name AS staff_name, s.avatar_url AS staff_avatar_url,
            sv.name AS service_name, sv.category AS service_category
        FROM appointments a
        INNER JOIN clients  c  ON c.tenant_id  = a.tenant_id AND c.id  = a.client_id
        INNER JOIN staff    s  ON s.tenant_id  = a.tenant_id AND s.id  = a.staff_id
        INNER JOIN services sv ON sv.tenant_id = a.tenant_id AND sv.id = a.service_id";

    /** @return list<array<string, mixed>> */
    public function list(int $tenantId, string $dateFrom, string $dateTo, ?int $staffId = null, ?string $status = null): array
    {
        [$where, $params] = $this->rangeFilter('a', $tenantId, $dateFrom, $dateTo, $staffId, $status);

        $rows = $this->fetchAll(
            self::SELECT . " WHERE {$where} ORDER BY a.appointment_date, a.start_time, s.name",
            $params,
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(self::SELECT . ' WHERE a.tenant_id = :tenant_id AND a.id = :id', [
            'tenant_id' => $tenantId,
            'id'        => $id,
        ]);

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return list<array<string, mixed>> Historial reciente del cliente. */
    public function forClient(int $tenantId, int $clientId, int $limit = 20): array
    {
        $rows = $this->fetchAll(
            self::SELECT . ' WHERE a.tenant_id = :tenant_id AND a.client_id = :client_id
              ORDER BY a.appointment_date DESC, a.start_time DESC LIMIT :limit',
            ['tenant_id' => $tenantId, 'client_id' => $clientId, 'limit' => $limit],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * Bloques ocupados del día (citas que bloquean agenda).
     *
     * @return list<array{staff_id:int, start_time:string, end_time:string, buffer_minutes:int}>
     */
    public function busyBlocks(int $tenantId, string $date): array
    {
        $rows = $this->fetchAll(
            "SELECT staff_id, start_time, end_time, buffer_minutes
             FROM appointments
             WHERE tenant_id = :tenant_id AND appointment_date = :appointment_date
               AND status NOT IN ('cancelled', 'no_show')
             ORDER BY staff_id, start_time",
            ['tenant_id' => $tenantId, 'appointment_date' => $date],
        );

        return array_map(static fn (array $r): array => [
            'staff_id'       => (int) $r['staff_id'],
            'start_time'     => Time::short($r['start_time']),
            'end_time'       => Time::short($r['end_time']),
            'buffer_minutes' => (int) $r['buffer_minutes'],
        ], $rows);
    }

    /**
     * Bloques ocupados por fecha y especialista dentro de un rango (para mapa de disponibilidad mensual).
     *
     * @return list<array{appointment_date:string, staff_id:int, start_time:string, end_time:string, buffer_minutes:int}>
     */
    public function busyBlocksForRange(int $tenantId, string $dateFrom, string $dateTo, ?int $staffId = null): array
    {
        $sql = "SELECT appointment_date, staff_id, start_time, end_time, buffer_minutes
                FROM appointments
                WHERE tenant_id = :tenant_id
                  AND appointment_date BETWEEN :date_from AND :date_to
                  AND status NOT IN ('cancelled', 'no_show')";
        $params = [
            'tenant_id' => $tenantId,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
        ];
        if ($staffId !== null) {
            $sql .= ' AND staff_id = :staff_id';
            $params['staff_id'] = $staffId;
        }
        $sql .= ' ORDER BY appointment_date, staff_id, start_time';

        return array_map(static fn (array $r): array => [
            'appointment_date' => (string) $r['appointment_date'],
            'staff_id'         => (int) $r['staff_id'],
            'start_time'       => Time::short($r['start_time']),
            'end_time'         => Time::short($r['end_time']),
            'buffer_minutes'   => (int) $r['buffer_minutes'],
        ], $this->fetchAll($sql, $params));
    }

    /**
     * ¿El bloque [start, blockEnd) choca con alguna cita activa del especialista?
     * Ocupación real de cada cita existente: start_time -> end_time + buffer_minutes.
     * FOR UPDATE: usar dentro de la transacción de reserva.
     */
    public function hasOverlap(
        int $tenantId,
        int $staffId,
        string $date,
        string $startTime,
        string $blockEndTime,
        ?int $excludeId = null,
    ): bool {
        $sql = "SELECT id FROM appointments
                WHERE tenant_id = :tenant_id
                  AND staff_id = :staff_id
                  AND appointment_date = :appointment_date
                  AND status NOT IN ('cancelled', 'no_show')
                  AND start_time < :new_block_end
                  AND DATE_ADD(end_time, INTERVAL buffer_minutes MINUTE) > :new_start";
        $params = [
            'tenant_id'        => $tenantId,
            'staff_id'         => $staffId,
            'appointment_date' => $date,
            'new_block_end'    => $blockEndTime,
            'new_start'        => $startTime,
        ];

        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params['exclude_id'] = $excludeId;
        }

        return $this->fetchOne($sql . ' LIMIT 1 FOR UPDATE', $params) !== null;
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, array $data): int
    {
        return $this->insertRow('appointments', $tenantId, self::only($data, self::WRITABLE));
    }

    public function updateStatus(int $tenantId, int $id, string $status): void
    {
        $this->updateRow('appointments', $tenantId, $id, ['status' => $status]);
    }

    /** IDs de servicios distintos que el cliente ya reservó (no cancelados/no_show) para habilitar retoques.
     *  @return list<int> */
    public function bookedServiceIdsForClient(int $tenantId, int $clientId): array
    {
        $rows = $this->fetchAll(
            "SELECT DISTINCT service_id
             FROM appointments
             WHERE tenant_id = :tenant_id
               AND client_id = :client_id
               AND status NOT IN ('cancelled', 'no_show')",
            ['tenant_id' => $tenantId, 'client_id' => $clientId],
        );

        return array_values(array_map(static fn (array $r): int => (int) $r['service_id'], $rows));
    }

    /** Reagenda fecha, hora y especialista conservando pago y datos originales. */
    public function reschedule(
        int $tenantId,
        int $id,
        string $date,
        string $startTime,
        string $endTime,
        int $staffId,
        ?string $paymentDueAt = null,
    ): void {
        $data = [
            'appointment_date' => $date,
            'start_time'       => $startTime,
            'end_time'         => $endTime,
            'staff_id'         => $staffId,
        ];
        if ($paymentDueAt !== null) {
            $data['payment_due_at'] = $paymentDueAt;
        }
        $this->updateRow('appointments', $tenantId, $id, $data);
    }

    /**
     * Actualiza automáticamente el estado de citas no canceladas según la hora actual:
     *   - Si es un retoque por pagar y venció su fecha límite -> cancelled (libera espacio)
     *   - Si ya inició y aún no termina -> in_progress (En proceso)
     *   - Si ya pasó su hora de término -> completed (Completada, estado final)
     */
    public function syncTimeStatuses(int $tenantId): void
    {
        $now = new DateTimeImmutable('now');
        $nowStr = $now->format('Y-m-d H:i:s');
        $today = $now->format('Y-m-d');
        $time = $now->format('H:i:s');

        $this->run(
            "UPDATE appointments
             SET status = 'cancelled'
             WHERE tenant_id = :tenant_id
               AND is_retouch = 1
               AND payment_status IN ('unpaid', 'pending')
               AND payment_due_at IS NOT NULL
               AND payment_due_at < :now_dt
               AND status IN ('pending', 'confirmed')",
            [
                'tenant_id' => $tenantId,
                'now_dt'    => $nowStr,
            ],
        );

        $this->run(
            "UPDATE appointments
             SET status = 'completed'
             WHERE tenant_id = :tenant_id
               AND status IN ('pending', 'confirmed', 'in_progress')
               AND (
                   appointment_date < :today_a
                   OR (appointment_date = :today_b AND end_time <= :now_time)
               )",
            [
                'tenant_id' => $tenantId,
                'today_a'   => $today,
                'today_b'   => $today,
                'now_time'  => $time,
            ],
        );

        $this->run(
            "UPDATE appointments
             SET status = 'in_progress'
             WHERE tenant_id = :tenant_id
               AND status IN ('pending', 'confirmed')
               AND appointment_date = :today
               AND start_time <= :now_start
               AND end_time > :now_end",
            [
                'tenant_id' => $tenantId,
                'today'     => $today,
                'now_start' => $time,
                'now_end'   => $time,
            ],
        );
    }

    public function updatePayment(int $tenantId, int $id, string $paymentStatus, float $depositAmount, ?string $mpPaymentId): void
    {
        $this->run(
            'UPDATE appointments
             SET payment_status = :payment_status,
                 deposit_amount = :deposit_amount,
                 mp_payment_id = COALESCE(:mp_payment_id, mp_payment_id)
             WHERE tenant_id = :tenant_id AND id = :id',
            [
                'payment_status' => $paymentStatus,
                'deposit_amount' => $depositAmount,
                'mp_payment_id'  => $mpPaymentId,
                'tenant_id'      => $tenantId,
                'id'             => $id,
            ],
        );
    }

    /** KPIs del rango (tarjetas superiores de la agenda). */
    public function summary(int $tenantId, string $dateFrom, string $dateTo, ?int $staffId = null): array
    {
        [$where, $params] = $this->rangeFilter('a', $tenantId, $dateFrom, $dateTo, $staffId, null);

        $row = $this->fetchOne(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(a.status = 'pending'), 0)     AS pending,
                    COALESCE(SUM(a.status = 'confirmed'), 0)   AS confirmed,
                    COALESCE(SUM(a.status = 'in_progress'), 0) AS in_progress,
                    COALESCE(SUM(a.status = 'completed'), 0)   AS completed,
                    COALESCE(SUM(a.status = 'cancelled'), 0)   AS cancelled,
                    COALESCE(SUM(a.status = 'no_show'), 0)     AS no_show,
                    COALESCE(SUM(CASE WHEN a.status IN ('pending', 'confirmed', 'in_progress', 'completed') THEN a.total_price END), 0) AS estimated_revenue,
                    COALESCE(SUM(CASE WHEN a.status = 'completed' THEN a.total_price END), 0) AS completed_revenue
             FROM appointments a WHERE {$where}",
            $params,
        ) ?? [];

        $summary = array_map('intval', array_diff_key($row, array_flip(['estimated_revenue', 'completed_revenue'])));
        $summary['active'] = $summary['pending'] + $summary['confirmed'] + $summary['in_progress'] + $summary['completed'];
        $summary['estimated_revenue'] = (float) $row['estimated_revenue'];
        $summary['completed_revenue'] = (float) $row['completed_revenue'];

        return $summary;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function rangeFilter(string $alias, int $tenantId, string $from, string $to, ?int $staffId, ?string $status): array
    {
        $where = "{$alias}.tenant_id = :tenant_id AND {$alias}.appointment_date BETWEEN :date_from AND :date_to";
        $params = ['tenant_id' => $tenantId, 'date_from' => $from, 'date_to' => $to];

        if ($staffId !== null) {
            $where .= " AND {$alias}.staff_id = :staff_id";
            $params['staff_id'] = $staffId;
        }
        if ($status !== null) {
            $where .= " AND {$alias}.status = :status";
            $params['status'] = $status;
        }

        return [$where, $params];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['start_time'] = Time::short($row['start_time']);
        $row['end_time'] = Time::short($row['end_time']);
        $row['buffer_minutes'] = (int) $row['buffer_minutes'];
        $row['blocked_until'] = Time::fromMinutes(Time::toMinutes($row['end_time']) + $row['buffer_minutes']);
        $row['client_membership_id'] = isset($row['client_membership_id']) && $row['client_membership_id'] !== null ? (int) $row['client_membership_id'] : null;
        $row['has_active_membership'] = (bool) ($row['has_active_membership'] ?? false);
        $row['is_retouch'] = (bool) ($row['is_retouch'] ?? false);
        $row['total_price'] = (float) $row['total_price'];
        $row['deposit_amount'] = (float) ($row['deposit_amount'] ?? 0);
        $row['payment_status'] = (string) ($row['payment_status'] ?? 'unpaid');
        $row['payment_method'] = isset($row['payment_method']) && $row['payment_method'] !== '' ? (string) $row['payment_method'] : null;
        $row['payment_due_at'] = isset($row['payment_due_at']) && $row['payment_due_at'] !== '' ? (string) $row['payment_due_at'] : null;
        $row['client_no_show_count'] = (int) $row['client_no_show_count'];

        return $row;
    }
}
