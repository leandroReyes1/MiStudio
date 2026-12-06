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
