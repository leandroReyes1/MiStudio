<?php

declare(strict_types=1);

namespace App\Repositories;

final class ChatRepository extends Repository
{
    /** @return list<array<string, mixed>> */
    public function listThread(int $tenantId, int $clientId, int $limit = 120): array
    {
        $rows = $this->fetchAll(
            'SELECT * FROM (
                 SELECT id, client_id, sender_type, message, is_read, created_at
                 FROM chat_messages
                 WHERE tenant_id = :tenant_id AND client_id = :client_id
                 ORDER BY id DESC
                 LIMIT :limit
             ) recent
             ORDER BY recent.id ASC',
            [
                'tenant_id' => $tenantId,
                'client_id' => $clientId,
                'limit'     => max(1, min(300, $limit)),
            ],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT id, client_id, sender_type, message, is_read, created_at
             FROM chat_messages
             WHERE tenant_id = :tenant_id AND id = :id
             LIMIT 1',
            ['tenant_id' => $tenantId, 'id' => $id],
        );

        return $row === null ? null : $this->hydrate($row);
    }

    /** @return array<string, mixed> */
    public function create(int $tenantId, int $clientId, string $senderType, string $message): array
    {
        $id = $this->insertRow('chat_messages', $tenantId, [
            'client_id'   => $clientId,
            'sender_type' => $senderType,
            'message'     => $message,
            'is_read'     => 0,
        ]);

        return $this->find($tenantId, $id) ?? [
            'id'          => $id,
            'client_id'   => $clientId,
            'sender_type' => $senderType,
            'message'     => $message,
            'is_read'     => false,
            'created_at'  => date('Y-m-d H:i:s'),
        ];
    }

    public function markReadFromSender(int $tenantId, int $clientId, string $senderType): void
    {
        $this->run(
            'UPDATE chat_messages
             SET is_read = 1
             WHERE tenant_id = :tenant_id
               AND client_id = :client_id
               AND sender_type = :sender_type
               AND is_read = 0',
            [
                'tenant_id'   => $tenantId,
                'client_id'   => $clientId,
                'sender_type' => $senderType,
            ],
        );
    }

    public function unreadCountFromSender(int $tenantId, int $clientId, string $senderType): int
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total
             FROM chat_messages
             WHERE tenant_id = :tenant_id
               AND client_id = :client_id
               AND sender_type = :sender_type
               AND is_read = 0',
            [
                'tenant_id'   => $tenantId,
                'client_id'   => $clientId,
                'sender_type' => $senderType,
            ],
        );

        return (int) ($row['total'] ?? 0);
    }

    /** @return array{total: int, by_client: array<int, int>} */
    public function unreadSummaryForAdmin(int $tenantId): array
    {
        $rows = $this->fetchAll(
            "SELECT client_id, COUNT(*) AS unread
             FROM chat_messages
             WHERE tenant_id = :tenant_id
               AND sender_type = 'client'
               AND is_read = 0
             GROUP BY client_id",
            ['tenant_id' => $tenantId],
        );

        $byClient = [];
        $total = 0;
        foreach ($rows as $r) {
            $cid = (int) $r['client_id'];
            $cnt = (int) $r['unread'];
            $byClient[$cid] = $cnt;
            $total += $cnt;
        }

        return [
            'total'     => $total,
            'by_client' => $byClient,
        ];
    }

    /**
     * Bandeja centralizada de conversaciones por tenant en una sola consulta SQL eficiente (sin N+1),
     * ordenada por actividad más reciente.
     *
     * @return list<array<string, mixed>>
     */
    public function inboxForAdmin(int $tenantId, ?string $query = null, bool $onlyUnread = false, int $limit = 100): array
    {
        $where = ['c.tenant_id = :tenant_id_c'];
        $params = [
            'tenant_id_agg' => $tenantId,
            'tenant_id_msg' => $tenantId,
            'tenant_id_c'   => $tenantId,
            'limit'         => max(1, min(200, $limit)),
        ];

        $q = trim((string) ($query ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $digits = preg_replace('/\D+/', '', $q) ?? '';
            $where[] = '(c.name LIKE :q_name OR c.phone LIKE :q_phone)';
            $params['q_name'] = $like;
            $params['q_phone'] = $digits !== '' ? '%' . $digits . '%' : $like;
        }
        if ($onlyUnread) {
            $where[] = 'agg.unread_count > 0';
        }

        $sql = "SELECT
                    c.id AS client_id,
                    c.name AS client_name,
                    c.phone AS client_phone,
                    c.email AS client_email,
                    c.avatar_url AS client_avatar_url,
                    last_msg.id AS last_message_id,
                    last_msg.sender_type AS last_sender_type,
                    last_msg.message AS last_message,
                    last_msg.created_at AS last_message_at,
                    agg.unread_count
                FROM (
                    SELECT
                        client_id,
                        MAX(id) AS last_message_id,
                        SUM(CASE WHEN sender_type = 'client' AND is_read = 0 THEN 1 ELSE 0 END) AS unread_count
                    FROM chat_messages
                    WHERE tenant_id = :tenant_id_agg
                    GROUP BY client_id
                ) agg
                INNER JOIN chat_messages last_msg
                    ON last_msg.tenant_id = :tenant_id_msg AND last_msg.id = agg.last_message_id
                INNER JOIN clients c
                    ON c.tenant_id = last_msg.tenant_id AND c.id = agg.client_id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY last_msg.id DESC
                LIMIT :limit';

        $rows = $this->fetchAll($sql, $params);

        return array_map(static fn (array $r): array => [
            'client_id'        => (int) $r['client_id'],
            'client_name'      => (string) $r['client_name'],
            'client_phone'     => (string) ($r['client_phone'] ?? ''),
            'client_email'     => $r['client_email'] !== null ? (string) $r['client_email'] : null,
            'client_avatar_url' => $r['client_avatar_url'] !== null ? (string) $r['client_avatar_url'] : null,
            'last_message_id'  => (int) $r['last_message_id'],
            'last_sender_type' => (string) $r['last_sender_type'],
            'last_message'     => (string) $r['last_message'],
            'last_message_at'  => (string) $r['last_message_at'],
            'unread_count'     => (int) $r['unread_count'],
        ], $rows);
    }

    /** Elimina mensajes expirados del negocio según su ventana de retención (en días). */
    public function purgeExpired(int $tenantId, int $retentionDays): int
    {
        $days = max(1, min(365, $retentionDays));

        return $this->run(
            "DELETE FROM chat_messages
             WHERE tenant_id = :tenant_id
               AND created_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)",
            ['tenant_id' => $tenantId],
        )->rowCount();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['client_id'] = (int) $row['client_id'];
        $row['is_read'] = (bool) ((int) $row['is_read']);

        return $row;
    }
}
