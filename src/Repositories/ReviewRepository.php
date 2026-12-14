<?php

declare(strict_types=1);

namespace App\Repositories;

/** Repositorio multi-tenant de reseñas y calificaciones con estrellas de cada estudio. */
final class ReviewRepository extends Repository
{
    /**
     * Resumen estadístico de reseñas (promedio, total, sin responder y distribución 5..1).
     *
     * @return array{average: float, total: int, visible_total: int, unreplied_count: int, distribution: array<int, int>}
     */
    public function summary(int $tenantId, bool $onlyVisible = true): array
    {
        $whereVis = $onlyVisible ? ' AND is_visible = 1' : '';
        $row = $this->fetchOne(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN is_visible = 1 THEN 1 ELSE 0 END) AS visible_total,
                ROUND(AVG(rating), 1) AS avg_rating,
                SUM(CASE WHEN owner_reply IS NULL OR TRIM(owner_reply) = '' THEN 1 ELSE 0 END) AS unreplied_count,
                SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) AS r5,
                SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) AS r4,
                SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) AS r3,
                SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) AS r2,
                SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS r1
             FROM studio_reviews
             WHERE tenant_id = :tenant_id{$whereVis}",
            ['tenant_id' => $tenantId],
        ) ?? [];

        return [
            'average'         => isset($row['avg_rating']) && $row['avg_rating'] !== null ? round((float) $row['avg_rating'], 1) : 0.0,
            'total'           => (int) ($row['total'] ?? 0),
            'visible_total'   => (int) ($row['visible_total'] ?? 0),
            'unreplied_count' => (int) ($row['unreplied_count'] ?? 0),
            'distribution'    => [
                5 => (int) ($row['r5'] ?? 0),
                4 => (int) ($row['r4'] ?? 0),
                3 => (int) ($row['r3'] ?? 0),
                2 => (int) ($row['r2'] ?? 0),
                1 => (int) ($row['r1'] ?? 0),
            ],
        ];
    }

    public function unrepliedCount(int $tenantId): int
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS total
             FROM studio_reviews
             WHERE tenant_id = :tenant_id
               AND (owner_reply IS NULL OR TRIM(owner_reply) = '')",
            ['tenant_id' => $tenantId],
        );

        return (int) ($row['total'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public function listPublic(int $tenantId, int $limit = 100): array
    {
        $rows = $this->fetchAll(
            "SELECT r.id, r.client_id, r.appointment_id, r.rating, r.comment,
                    r.owner_reply, r.replied_at, r.is_visible, r.created_at,
                    COALESCE(c.name, 'Cliente') AS client_name,
                    COALESCE(s.name, 'Servicio') AS service_name,
                    a.appointment_date
             FROM studio_reviews r
             LEFT JOIN clients c ON c.tenant_id = r.tenant_id AND c.id = r.client_id
             LEFT JOIN appointments a ON a.tenant_id = r.tenant_id AND a.id = r.appointment_id
             LEFT JOIN services s ON s.tenant_id = a.tenant_id AND s.id = a.service_id
             WHERE r.tenant_id = :tenant_id AND r.is_visible = 1
             ORDER BY r.id DESC
             LIMIT :limit",
            ['tenant_id' => $tenantId, 'limit' => max(1, min(200, $limit))],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return list<array<string, mixed>> */
    public function listAdmin(int $tenantId, ?string $filter = null, ?int $rating = null, int $limit = 150): array
    {
        $where = ['r.tenant_id = :tenant_id'];
        $params = ['tenant_id' => $tenantId, 'limit' => max(1, min(300, $limit))];

        if ($filter === 'unreplied') {
            $where[] = "(r.owner_reply IS NULL OR TRIM(r.owner_reply) = '')";
        } elseif ($filter === 'hidden') {
            $where[] = 'r.is_visible = 0';
        }

        if ($rating !== null && $rating >= 1 && $rating <= 5) {
            $where[] = 'r.rating = :rating';
            $params['rating'] = $rating;
        }

        $rows = $this->fetchAll(
            "SELECT r.id, r.client_id, r.appointment_id, r.rating, r.comment,
                    r.owner_reply, r.replied_at, r.is_visible, r.created_at,
                    COALESCE(c.name, 'Cliente') AS client_name,
                    COALESCE(c.phone, '') AS client_phone,
                    COALESCE(s.name, 'Servicio') AS service_name,
                    a.appointment_date
             FROM studio_reviews r
             LEFT JOIN clients c ON c.tenant_id = r.tenant_id AND c.id = r.client_id
             LEFT JOIN appointments a ON a.tenant_id = r.tenant_id AND a.id = r.appointment_id
             LEFT JOIN services s ON s.tenant_id = a.tenant_id AND s.id = a.service_id
             WHERE " . implode(' AND ', $where) . '
             ORDER BY r.id DESC
             LIMIT :limit',
            $params,
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            "SELECT r.id, r.client_id, r.appointment_id, r.rating, r.comment,
                    r.owner_reply, r.replied_at, r.is_visible, r.created_at,
                    COALESCE(c.name, 'Cliente') AS client_name,
                    COALESCE(s.name, 'Servicio') AS service_name,
                    a.appointment_date
             FROM studio_reviews r
             LEFT JOIN clients c ON c.tenant_id = r.tenant_id AND c.id = r.client_id
             LEFT JOIN appointments a ON a.tenant_id = r.tenant_id AND a.id = r.appointment_id
             LEFT JOIN services s ON s.tenant_id = a.tenant_id AND s.id = a.service_id
             WHERE r.tenant_id = :tenant_id AND r.id = :id
             LIMIT 1",
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Citas completadas del cliente que aún no tienen reseña publicada.
     *
     * @param list<int> $clientIds
     * @return list<array<string, mixed>>
     */
    public function eligibleAppointmentsForClient(int $tenantId, array $clientIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $clientIds))));
        if ($ids === []) {
            return [];
        }

        $ph = [];
        $params = ['tenant_id' => $tenantId];
        foreach ($ids as $i => $cid) {
            $k = "cid_{$i}";
            $ph[] = ":{$k}";
            $params[$k] = $cid;
        }
        $in = implode(', ', $ph);

        $rows = $this->fetchAll(
            "SELECT a.id, a.appointment_date, a.start_time,
                    COALESCE(s.name, 'Servicio') AS service_name,
                    COALESCE(st.name, '') AS staff_name
             FROM appointments a
             LEFT JOIN studio_reviews r ON r.tenant_id = a.tenant_id AND r.appointment_id = a.id
             LEFT JOIN services s ON s.tenant_id = a.tenant_id AND s.id = a.service_id
             LEFT JOIN staff st ON st.tenant_id = a.tenant_id AND st.id = a.staff_id
             WHERE a.tenant_id = :tenant_id
               AND a.client_id IN ({$in})
               AND a.status = 'completed'
               AND r.id IS NULL
             ORDER BY a.appointment_date DESC, a.start_time DESC
             LIMIT 30",
            $params,
        );

        return array_map(static fn (array $r): array => [
            'id'               => (int) $r['id'],
            'appointment_date' => (string) $r['appointment_date'],
            'start_time'       => substr((string) $r['start_time'], 0, 5),
            'service_name'     => (string) $r['service_name'],
            'staff_name'       => (string) $r['staff_name'],
        ], $rows);
    }

    /**
     * Verifica si el cliente tiene al menos una cita completada en este estudio.
     *
     * @param list<int> $clientIds
     */
    public function countCompletedForClient(int $tenantId, array $clientIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $clientIds))));
        if ($ids === []) {
            return 0;
        }
        $ph = [];
        $params = ['tenant_id' => $tenantId];
        foreach ($ids as $i => $cid) {
            $k = "cid_{$i}";
            $ph[] = ":{$k}";
            $params[$k] = $cid;
        }
        $in = implode(', ', $ph);

        $row = $this->fetchOne(
            "SELECT COUNT(*) AS total FROM appointments
             WHERE tenant_id = :tenant_id AND client_id IN ({$in}) AND status = 'completed'",
            $params,
        );

        return (int) ($row['total'] ?? 0);
    }

    public function create(int $tenantId, int $clientId, int $appointmentId, int $rating, string $comment): int
    {
        return $this->insertRow('studio_reviews', $tenantId, [
            'client_id'      => $clientId,
            'appointment_id' => $appointmentId,
            'rating'         => max(1, min(5, $rating)),
            'comment'        => $comment,
            'is_visible'     => 1,
        ]);
    }

    public function setReply(int $tenantId, int $id, ?string $reply): void
    {
        $clean = $reply !== null ? trim($reply) : '';
        $this->run(
            'UPDATE studio_reviews
             SET owner_reply = :reply,
                 replied_at = :replied_at
             WHERE tenant_id = :tenant_id AND id = :id',
            [
                'reply'      => $clean !== '' ? $clean : null,
                'replied_at' => $clean !== '' ? date('Y-m-d H:i:s') : null,
                'tenant_id'  => $tenantId,
                'id'         => $id,
            ],
        );
    }

    public function setVisibility(int $tenantId, int $id, bool $visible): void
    {
        $this->updateRow('studio_reviews', $tenantId, $id, [
            'is_visible' => $visible ? 1 : 0,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['client_id'] = (int) $row['client_id'];
        $row['appointment_id'] = (int) $row['appointment_id'];
        $row['rating'] = (int) $row['rating'];
        $row['is_visible'] = (bool) ((int) ($row['is_visible'] ?? 1));
        $row['owner_reply'] = ($row['owner_reply'] !== null && trim((string) $row['owner_reply']) !== '')
            ? (string) $row['owner_reply']
            : null;

        return $row;
    }
}
