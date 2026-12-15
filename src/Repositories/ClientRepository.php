<?php

declare(strict_types=1);

namespace App\Repositories;

final class ClientRepository extends Repository
{
    private const WRITABLE = ['name', 'phone', 'technical_notes'];

    /** Columnas + estadísticas (las subconsultas se correlacionan por tenant_id). */
    private const SELECT = "SELECT c.id, c.name, c.phone, c.email, c.avatar_url, c.technical_notes, c.no_show_count, c.created_at, c.updated_at,
            (SELECT COUNT(*) FROM appointments a
              WHERE a.tenant_id = c.tenant_id AND a.client_id = c.id) AS appointments_count,
            (SELECT MAX(a2.appointment_date) FROM appointments a2
              WHERE a2.tenant_id = c.tenant_id AND a2.client_id = c.id AND a2.status = 'completed') AS last_visit,
            (SELECT COUNT(*) FROM chat_messages cm
              WHERE cm.tenant_id = c.tenant_id AND cm.client_id = c.id AND cm.sender_type = 'client' AND cm.is_read = 0
                AND cm.created_at >= DATE_SUB(NOW(), INTERVAL COALESCE((SELECT t.chat_retention_days FROM tenants t WHERE t.id = c.tenant_id), 7) DAY)) AS unread_chat_count,
            EXISTS(SELECT 1 FROM client_memberships cmem
              WHERE cmem.tenant_id = c.tenant_id AND cmem.client_id = c.id
                AND cmem.status = 'active' AND cmem.payment_status = 'paid'
                AND cmem.expires_at >= NOW() AND cmem.sessions_used < cmem.sessions_total) AS has_active_membership,
            (SELECT CONCAT(p.current_stamps, '/', lc.stamps_required)
              FROM client_loyalty_progress p
              INNER JOIN loyalty_cards lc ON lc.tenant_id = p.tenant_id AND lc.id = p.loyalty_card_id AND lc.is_active = 1
              WHERE p.tenant_id = c.tenant_id AND p.client_id = c.id AND p.current_stamps > 0
              ORDER BY p.ready_to_redeem DESC, p.current_stamps DESC LIMIT 1) AS loyalty_badge
        FROM clients c";

    /** @return list<array<string, mixed>> */
    public function search(int $tenantId, ?string $query, int $limit, int $offset): array
    {
        [$where, $params] = $this->searchFilter($tenantId, $query);

        $rows = $this->fetchAll(
            self::SELECT . " WHERE {$where} ORDER BY c.name LIMIT :limit OFFSET :offset",
            $params + ['limit' => $limit, 'offset' => $offset],
        );

        return array_map($this->hydrate(...), $rows);
    }

    public function count(int $tenantId, ?string $query): int
    {
        [$where, $params] = $this->searchFilter($tenantId, $query);

        return (int) $this->fetchOne("SELECT COUNT(*) AS total FROM clients c WHERE {$where}", $params)['total'];
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            self::SELECT . ' WHERE c.tenant_id = :tenant_id AND c.id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed>|null */
    public function findByPhone(int $tenantId, string $phone): ?array
    {
        $row = $this->fetchOne(
            self::SELECT . ' WHERE c.tenant_id = :tenant_id AND c.phone = :phone',
            ['tenant_id' => $tenantId, 'phone' => $phone],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /**
     * Upsert atómico por (tenant_id, phone). Devuelve el id del cliente nuevo o existente.
     * Si ya existe NO se sobrescribe su nombre (evita que un tercero altere la ficha).
     */
    public function upsertByPhone(int $tenantId, string $name, string $phone): int
    {
        $this->run(
            'INSERT INTO clients (tenant_id, name, phone) VALUES (:tenant_id, :name, :phone)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
            ['tenant_id' => $tenantId, 'name' => $name, 'phone' => $phone],
        );

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, array $data): void
    {
        $this->updateRow('clients', $tenantId, $id, self::only($data, self::WRITABLE));
    }

    /** @return array<string, mixed>|null */
    public function findAuthById(int $tenantId, int $id): ?array
    {
        return $this->fetchOne(
            'SELECT id, global_user_id, name, phone, email, email_verified_at, avatar_url, password_hash, google_id, google_sub FROM clients
             WHERE tenant_id = :tenant_id AND id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $id],
        );
    }

    /** @return array<string, mixed>|null */
    public function findAuthByGlobalUser(int $tenantId, int $globalUserId): ?array
    {
        return $this->fetchOne(
            'SELECT id, global_user_id, name, phone, email, email_verified_at, avatar_url, password_hash, google_id, google_sub FROM clients
             WHERE tenant_id = :tenant_id AND global_user_id = :global_user_id LIMIT 1',
            ['tenant_id' => $tenantId, 'global_user_id' => $globalUserId],
        );
    }

    /** @return array<string, mixed>|null */
    public function findAuthByEmail(int $tenantId, string $email): ?array
    {
        return $this->fetchOne(
            'SELECT id, global_user_id, name, phone, email, email_verified_at, avatar_url, password_hash, google_id, google_sub FROM clients
             WHERE tenant_id = :tenant_id AND LOWER(TRIM(email)) = :email LIMIT 1',
            ['tenant_id' => $tenantId, 'email' => strtolower(trim($email))],
        );
    }

    /** @return list<array<string, mixed>> */
    public function findAllAuthByEmail(int $tenantId, string $email): array
    {
        return $this->fetchAll(
            'SELECT id, global_user_id, name, phone, email, email_verified_at, avatar_url, password_hash, google_id, google_sub, technical_notes, no_show_count FROM clients
             WHERE tenant_id = :tenant_id AND LOWER(TRIM(email)) = :email ORDER BY id ASC',
            ['tenant_id' => $tenantId, 'email' => strtolower(trim($email))],
        );
    }

    /** @return array<string, mixed>|null */
    public function findAuthByPhone(int $tenantId, string $phone): ?array
    {
        return $this->fetchOne(
            'SELECT id, global_user_id, name, phone, email, email_verified_at, avatar_url, password_hash, google_id, google_sub FROM clients
             WHERE tenant_id = :tenant_id AND phone = :phone LIMIT 1',
            ['tenant_id' => $tenantId, 'phone' => $phone],
        );
    }

    /** @return array<string, mixed>|null */
    public function findAuthByGoogle(int $tenantId, string $googleId): ?array
    {
        return $this->fetchOne(
            'SELECT id, global_user_id, name, phone, email, email_verified_at, avatar_url, password_hash, google_id, google_sub FROM clients
             WHERE tenant_id = :tenant_id AND (google_sub = :sub OR google_id = :google_id) LIMIT 1',
            ['tenant_id' => $tenantId, 'sub' => $googleId, 'google_id' => $googleId],
        );
    }

    /** @return array<string, mixed>|null */
    public function findAuthByGoogleSub(int $tenantId, string $googleSub): ?array
    {
        return $this->findAuthByGoogle($tenantId, $googleSub);
    }

    /** @param array<string, mixed> $data */
    public function createAccount(int $tenantId, array $data): int
    {
        return $this->insertRow('clients', $tenantId, self::only($data, ['global_user_id', 'name', 'phone', 'email', 'email_verified_at', 'avatar_url', 'password_hash', 'google_id', 'google_sub']));
    }

    /** @param array<string, mixed> $data */
    public function linkAccount(int $tenantId, int $id, array $data): void
    {
        $this->updateRow('clients', $tenantId, $id, self::only($data, ['global_user_id', 'name', 'phone', 'email', 'email_verified_at', 'avatar_url', 'password_hash', 'google_id', 'google_sub']));
    }

    /**
     * Fusiona una ficha local de invitado ($sourceClientId) dentro de la ficha autenticada ($targetClientId)
     * dentro del mismo tenant, reasignando citas, pedidos, lealtad, membresías, chat, llamadas, reseñas,
     * notificaciones, direcciones y suscripciones push sin duplicar registros.
     */
    public function mergeGuestClientInto(int $tenantId, int $sourceClientId, int $targetClientId): void
    {
        if ($sourceClientId <= 0 || $targetClientId <= 0 || $sourceClientId === $targetClientId) {
            return;
        }

        $source = $this->fetchOne(
            'SELECT id, global_user_id, phone, avatar_url, technical_notes, no_show_count FROM clients WHERE tenant_id = :tenant_id AND id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $sourceClientId],
        );
        $target = $this->fetchOne(
            'SELECT id, global_user_id, phone, avatar_url, technical_notes, no_show_count FROM clients WHERE tenant_id = :tenant_id AND id = :id LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $targetClientId],
        );
        if ($source === null || $target === null) {
            return;
        }

        $params = [
            'target_id' => $targetClientId,
            'tenant_id' => $tenantId,
            'source_id' => $sourceClientId,
        ];

        // Tablas estándar con (tenant_id, client_id)
        foreach ([
            'appointments',
            'product_orders',
            'client_memberships',
            'chat_messages',
            'call_sessions',
            'client_notifications',
            'client_addresses',
            'push_subscriptions',
        ] as $table) {
            try {
                $this->run(
                    "UPDATE {$table} SET client_id = :target_id WHERE tenant_id = :tenant_id AND client_id = :source_id",
                    $params,
                );
            } catch (\Throwable) {
                // Ignorar si la tabla aún no existe en entornos antiguos
            }
        }

        // studio_reviews: evitar colisión de UNIQUE (tenant_id, appointment_id)
        try {
            $this->run(
                'UPDATE studio_reviews SET client_id = :target_id WHERE tenant_id = :tenant_id AND client_id = :source_id',
                $params,
            );
        } catch (\Throwable) {
        }

        // Tarjetas de lealtad: fusionar progreso si ambos tenían la misma tarjeta
        try {
            $sourceProgress = $this->fetchAll(
                'SELECT id, loyalty_card_id, current_stamps, redemptions_count, ready_to_redeem, completed_at, last_stamped_at
                 FROM client_loyalty_progress WHERE tenant_id = :tenant_id AND client_id = :source_id',
                ['tenant_id' => $tenantId, 'source_id' => $sourceClientId],
            );
            foreach ($sourceProgress as $sp) {
                $cardId = (int) $sp['loyalty_card_id'];
                $existing = $this->fetchOne(
                    'SELECT id, current_stamps, redemptions_count, ready_to_redeem
                     FROM client_loyalty_progress WHERE tenant_id = :tenant_id AND loyalty_card_id = :card_id AND client_id = :target_id LIMIT 1',
                    ['tenant_id' => $tenantId, 'card_id' => $cardId, 'target_id' => $targetClientId],
                );
                if ($existing !== null) {
                    $this->run(
                        'UPDATE client_loyalty_progress
                         SET current_stamps = current_stamps + :add_stamps,
                             redemptions_count = redemptions_count + :add_redemptions,
                             ready_to_redeem = GREATEST(ready_to_redeem, :ready)
                         WHERE tenant_id = :tenant_id AND id = :id',
                        [
                            'add_stamps'      => (int) $sp['current_stamps'],
                            'add_redemptions' => (int) $sp['redemptions_count'],
                            'ready'           => (int) $sp['ready_to_redeem'],
                            'tenant_id'       => $tenantId,
                            'id'              => (int) $existing['id'],
                        ],
                    );
                    $this->run(
                        'UPDATE client_loyalty_events SET client_id = :target_id, progress_id = :target_progress
                         WHERE tenant_id = :tenant_id AND progress_id = :source_progress',
                        [
                            'target_id'       => $targetClientId,
                            'target_progress' => (int) $existing['id'],
                            'tenant_id'       => $tenantId,
                            'source_progress' => (int) $sp['id'],
                        ],
                    );
                    $this->run(
                        'DELETE FROM client_loyalty_progress WHERE tenant_id = :tenant_id AND id = :id',
                        ['tenant_id' => $tenantId, 'id' => (int) $sp['id']],
                    );
                } else {
                    $this->run(
                        'UPDATE client_loyalty_progress SET client_id = :target_id WHERE tenant_id = :tenant_id AND id = :id',
                        ['target_id' => $targetClientId, 'tenant_id' => $tenantId, 'id' => (int) $sp['id']],
                    );
                    $this->run(
                        'UPDATE client_loyalty_events SET client_id = :target_id WHERE tenant_id = :tenant_id AND progress_id = :pid',
                        ['target_id' => $targetClientId, 'tenant_id' => $tenantId, 'pid' => (int) $sp['id']],
                    );
                }
            }
            $this->run(
                'UPDATE client_loyalty_events SET client_id = :target_id WHERE tenant_id = :tenant_id AND client_id = :source_id',
                $params,
            );
        } catch (\Throwable) {
        }

        // Conservar notas técnicas, conteo de inasistencias y foto si el destino no tenía
        $patch = [];
        $sourceNotes = trim((string) ($source['technical_notes'] ?? ''));
        $targetNotes = trim((string) ($target['technical_notes'] ?? ''));
        if ($sourceNotes !== '') {
            $patch['technical_notes'] = $targetNotes !== ''
                ? ($targetNotes . "\n---\n" . $sourceNotes)
                : $sourceNotes;
        }
        $addNoShow = (int) ($source['no_show_count'] ?? 0);
        if ($addNoShow > 0) {
            $patch['no_show_count'] = (int) ($target['no_show_count'] ?? 0) + $addNoShow;
        }
        if (empty($target['avatar_url']) && !empty($source['avatar_url'])) {
            $patch['avatar_url'] = (string) $source['avatar_url'];
        }

        // Eliminar primero la fila de invitado para liberar posibles índices UNIQUE (phone/email)
        $this->run(
            'DELETE FROM clients WHERE tenant_id = :tenant_id AND id = :source_id',
            ['tenant_id' => $tenantId, 'source_id' => $sourceClientId],
        );

        if ($patch !== []) {
            $this->updateRow('clients', $tenantId, $targetClientId, $patch);
        }
    }

    public function updateAvatar(int $tenantId, int $id, ?string $avatarUrl): void
    {
        $this->updateRow('clients', $tenantId, $id, ['avatar_url' => $avatarUrl]);
    }

    public function syncGlobalAvatar(int $globalUserId, ?string $avatarUrl): void
    {
        $this->run(
            'UPDATE clients SET avatar_url = :avatar_url WHERE global_user_id = :global_user_id',
            ['avatar_url' => $avatarUrl, 'global_user_id' => $globalUserId],
        );
    }

    /** Sincroniza cambios de nombre/contraseña/datos en las fichas locales vinculadas al mismo usuario global. @param array<string, mixed> $data */
    public function syncGlobalNameAndPassword(int $globalUserId, array $data): void
    {
        $filtered = self::only($data, ['name', 'password_hash']);
        if ($filtered === []) {
            return;
        }
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($filtered)));
        $this->run("UPDATE clients SET {$sets} WHERE global_user_id = :global_user_id", $filtered + ['global_user_id' => $globalUserId]);
    }

    public function incrementNoShow(int $tenantId, int $id): void
    {
        $this->run(
            'UPDATE clients SET no_show_count = no_show_count + 1 WHERE tenant_id = :tenant_id AND id = :id',
            ['tenant_id' => $tenantId, 'id' => $id],
        );
    }

    public function decrementNoShow(int $tenantId, int $id): void
    {
        $this->run(
            'UPDATE clients SET no_show_count = no_show_count - 1
             WHERE tenant_id = :tenant_id AND id = :id AND no_show_count > 0',
            ['tenant_id' => $tenantId, 'id' => $id],
        );
    }

    /**
     * Devuelve todos los client.id del mismo tenant asociados al mismo cliente
     * (por id directo, correo o teléfono normalizado), útil cuando un cliente
     * agendó antes de vincular cuenta del portal.
     *
     * @param array<string, mixed> $client
     * @return list<int>
     */
    public function relatedIds(int $tenantId, array $client): array
    {
        $ids = [(int) $client['id']];
        $conds = [];
        $params = ['tenant_id' => $tenantId];

        $email = strtolower(trim((string) ($client['email'] ?? '')));
        if ($email !== '') {
            $conds[] = 'LOWER(TRIM(email)) = :email';
            $params['email'] = $email;
        }

        $phone = trim((string) ($client['phone'] ?? ''));
        if ($phone !== '') {
            $conds[] = 'phone = :phone';
            $params['phone'] = $phone;
        }

        if ($conds !== []) {
            $rows = $this->fetchAll(
                'SELECT id FROM clients WHERE tenant_id = :tenant_id AND (' . implode(' OR ', $conds) . ')',
                $params,
            );
            foreach ($rows as $r) {
                $cid = (int) $r['id'];
                if ($cid > 0 && !in_array($cid, $ids, true)) {
                    $ids[] = $cid;
                }
            }
        }

        return $ids;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function searchFilter(int $tenantId, ?string $query): array
    {
        $where = 'c.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($query !== null && $query !== '') {
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $digits = preg_replace('/\D+/', '', $query) ?? '';

            // Placeholders distintos: no se permite repetir nombres con prepares nativos.
            $where .= ' AND (c.name LIKE :q_name OR c.phone LIKE :q_phone)';
            $params['q_name'] = $like;
            $params['q_phone'] = $digits !== '' ? '%' . $digits . '%' : $like;
        }

        return [$where, $params];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['no_show_count'] = (int) $row['no_show_count'];
        $row['appointments_count'] = (int) $row['appointments_count'];
        $row['unread_chat_count'] = (int) ($row['unread_chat_count'] ?? 0);
        $row['has_active_membership'] = (bool) ($row['has_active_membership'] ?? false);

        return $row;
    }
}
