<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Notificaciones persistentes para clientes (confirmación, cancelación, recordatorios 2h y 30m).
 */
final class NotificationRepository extends Repository
{
    public function createOnce(
        int $tenantId,
        int $clientId,
        int $appointmentId,
        string $kind,
        string $title,
        string $body,
    ): void {
        $this->run(
            'INSERT IGNORE INTO client_notifications (tenant_id, client_id, appointment_id, kind, title, body)
             VALUES (:tenant_id, :client_id, :appointment_id, :kind, :title, :body)',
            [
                'tenant_id'      => $tenantId,
                'client_id'      => $clientId,
                'appointment_id' => $appointmentId,
                'kind'           => $kind,
                'title'          => mb_substr($title, 0, 160),
                'body'           => mb_substr($body, 0, 400),
            ],
        );
    }

    /** @return list<array<string, mixed>> */
    public function forClient(int $tenantId, int $clientId, int $limit = 30): array
    {
        $rows = $this->fetchAll(
            'SELECT id, appointment_id, kind, title, body, is_read, created_at
             FROM client_notifications
             WHERE tenant_id = :tenant_id AND client_id = :client_id
             ORDER BY id DESC LIMIT :limit',
            ['tenant_id' => $tenantId, 'client_id' => $clientId, 'limit' => $limit],
        );

        return array_map($this->hydrate(...), $rows);
    }

    /**
     * @param list<int> $appointmentIds
     * @return list<array<string, mixed>>
     */
    public function forAppointments(int $tenantId, array $appointmentIds, int $limit = 30): array
    {
        if ($appointmentIds === []) {
            return [];
        }

        $placeholders = [];
        $params = ['tenant_id' => $tenantId, 'limit' => $limit];
        foreach (array_values($appointmentIds) as $i => $aid) {
            $key = "aid_{$i}";
            $placeholders[] = ":{$key}";
            $params[$key] = (int) $aid;
        }

        $in = implode(', ', $placeholders);
        $rows = $this->fetchAll(
            "SELECT id, appointment_id, kind, title, body, is_read, created_at
             FROM client_notifications
             WHERE tenant_id = :tenant_id AND appointment_id IN ({$in})
             ORDER BY id DESC LIMIT :limit",
            $params,
        );

        return array_map($this->hydrate(...), $rows);
    }

    /** @param list<int> $ids */
    public function markReadByIds(int $tenantId, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $placeholders = [];
        $params = ['tenant_id' => $tenantId];
        foreach (array_values($ids) as $i => $id) {
            $key = "nid_{$i}";
            $placeholders[] = ":{$key}";
            $params[$key] = (int) $id;
        }

        $in = implode(', ', $placeholders);
        $this->run("UPDATE client_notifications SET is_read = 1 WHERE tenant_id = :tenant_id AND id IN ({$in})", $params);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        return [
            'id'             => (int) $row['id'],
            'appointment_id' => (int) $row['appointment_id'],
            'kind'           => (string) $row['kind'],
            'title'          => (string) $row['title'],
            'body'           => (string) $row['body'],
            'is_read'        => (bool) $row['is_read'],
            'created_at'     => (string) $row['created_at'],
        ];
    }
}
