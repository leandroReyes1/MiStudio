<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Polling liviano para notificaciones en tiempo real del Panel Admin:
 * nuevas citas, nuevos pedidos de tienda y mensajes sin leer de clientes.
 */
final class AlertsController extends Controller
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** GET /api/admin/alerts/poll */
    public function poll(Request $request, Response $response): Response
    {
        $tenantId = $this->tenantId($request);

        $apptStmt = $this->db->prepare(
            "SELECT a.id, a.appointment_date, a.start_time, a.status,
                    c.name AS client_name, s.name AS service_name
             FROM appointments a
             INNER JOIN clients c ON c.tenant_id = a.tenant_id AND c.id = a.client_id
             INNER JOIN services s ON s.tenant_id = a.tenant_id AND s.id = a.service_id
             WHERE a.tenant_id = :tid AND a.status <> 'cancelled'
             ORDER BY a.id DESC
             LIMIT 1"
        );
        $apptStmt->execute(['tid' => $tenantId]);
        $latestAppt = $apptStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $orderStmt = $this->db->prepare(
            "SELECT id, order_code, client_name, total_amount, status
             FROM product_orders
             WHERE tenant_id = :tid AND status <> 'cancelled'
             ORDER BY id DESC
             LIMIT 1"
        );
        $orderStmt->execute(['tid' => $tenantId]);
        $latestOrder = $orderStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $pendingOrdersStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM product_orders WHERE tenant_id = :tid AND status IN ('pending', 'ready')"
        );
        $pendingOrdersStmt->execute(['tid' => $tenantId]);
        $pendingOrders = (int) $pendingOrdersStmt->fetchColumn();

        $chatStmt = $this->db->prepare(
            "SELECT m.id, m.client_id, m.message, c.name AS client_name
             FROM chat_messages m
             INNER JOIN clients c ON c.tenant_id = m.tenant_id AND c.id = m.client_id
             WHERE m.tenant_id = :tid AND m.sender_type = 'client' AND m.is_read = 0
             ORDER BY m.id DESC
             LIMIT 1"
        );
        $chatStmt->execute(['tid' => $tenantId]);
        $latestChat = $chatStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $unreadStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM chat_messages WHERE tenant_id = :tid AND sender_type = 'client' AND is_read = 0"
        );
        $unreadStmt->execute(['tid' => $tenantId]);
        $chatUnreadTotal = (int) $unreadStmt->fetchColumn();

        // Recordatorios internos de citas próximas (1h y 15m) cuando el Admin tiene el panel abierto
        $upcomingReminders = [];
        try {
            $now = new \DateTimeImmutable('now');
            $today = $now->format('Y-m-d');
            $tomorrow = $now->modify('+1 day')->format('Y-m-d');
            $remStmt = $this->db->prepare(
                "SELECT a.id, a.appointment_date, a.start_time, a.staff_id,
                        c.name AS client_name, s.name AS service_name
                 FROM appointments a
                 INNER JOIN clients c ON c.tenant_id = a.tenant_id AND c.id = a.client_id
                 INNER JOIN services s ON s.tenant_id = a.tenant_id AND s.id = a.service_id
                 WHERE a.tenant_id = :tid
                   AND a.appointment_date IN (:today, :tomorrow)
                   AND a.status IN ('confirmed', 'pending')"
            );
            $remStmt->execute(['tid' => $tenantId, 'today' => $today, 'tomorrow' => $tomorrow]);
            $authRole = (string) ($request->getAttribute('auth_role') ?? 'admin');
            $authStaffId = $request->getAttribute('auth_staff_id');

            foreach ($remStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ($authRole === 'staff' && is_numeric($authStaffId) && (int) $r['staff_id'] !== (int) $authStaffId) {
                    continue;
                }
                $tStr = substr((string) $r['start_time'], 0, 5);
                $dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i', $r['appointment_date'] . ' ' . $tStr);
                if ($dt === false) {
                    continue;
                }
                $mins = (int) round(($dt->getTimestamp() - $now->getTimestamp()) / 60);
                if ($mins >= 55 && $mins <= 65) {
                    $upcomingReminders[] = [
                        'id'           => (int) $r['id'],
                        'window'       => '1h',
                        'start_time'   => $tStr,
                        'client_name'  => (string) $r['client_name'],
                        'service_name' => (string) $r['service_name'],
                        'message'      => "Cita en 1 hora · {$tStr} - {$r['client_name']} ({$r['service_name']})",
                    ];
                } elseif ($mins >= 10 && $mins <= 20) {
                    $upcomingReminders[] = [
                        'id'           => (int) $r['id'],
                        'window'       => '15m',
                        'start_time'   => $tStr,
                        'client_name'  => (string) $r['client_name'],
                        'service_name' => (string) $r['service_name'],
                        'message'      => "Cita en 15 min · {$tStr} - {$r['client_name']} ({$r['service_name']})",
                    ];
                }
            }
        } catch (\Throwable) {
            // Silencioso si hay error temporal
        }

        $reviewsUnreplied = 0;
        try {
            $revStmt = $this->db->prepare(
                "SELECT COUNT(*) FROM studio_reviews
                 WHERE tenant_id = :tid AND (owner_reply IS NULL OR TRIM(owner_reply) = '')"
            );
            $revStmt->execute(['tid' => $tenantId]);
            $reviewsUnreplied = (int) $revStmt->fetchColumn();
        } catch (\Throwable) {
            // Silencioso si la tabla aún no fue migrada
        }

        return $this->json($response, [
            'latest_appointment' => $latestAppt ? [
                'id'               => (int) $latestAppt['id'],
                'appointment_date' => (string) $latestAppt['appointment_date'],
                'start_time'       => substr((string) $latestAppt['start_time'], 0, 5),
                'status'           => (string) $latestAppt['status'],
                'client_name'      => (string) $latestAppt['client_name'],
                'service_name'     => (string) $latestAppt['service_name'],
            ] : null,
            'latest_order' => $latestOrder ? [
                'id'           => (int) $latestOrder['id'],
                'order_code'   => (string) $latestOrder['order_code'],
                'client_name'  => (string) $latestOrder['client_name'],
                'total_amount' => round((float) $latestOrder['total_amount'], 2),
                'status'       => (string) $latestOrder['status'],
            ] : null,
            'pending_orders_count'    => $pendingOrders,
            'chat_unread_total'       => $chatUnreadTotal,
            'reviews_unreplied_count' => $reviewsUnreplied,
            'latest_chat'             => $latestChat ? [
                'id'          => (int) $latestChat['id'],
                'client_id'   => (int) $latestChat['client_id'],
                'client_name' => (string) $latestChat['client_name'],
                'message'     => mb_substr((string) $latestChat['message'], 0, 120),
            ] : null,
            'upcoming_reminders'   => $upcomingReminders,
        ]);
    }
}
