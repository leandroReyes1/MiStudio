<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppointmentRepository;
use App\Repositories\NotificationRepository;
use DateTimeImmutable;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Genera y consulta notificaciones de citas (confirmación, cancelación,
 * recordatorios 2 horas antes y 30 minutos antes), tanto para clientes
 * con cuenta como para invitados con token de seguimiento de su cita.
 */
final class NotificationService
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly AppointmentRepository $appointments,
        private readonly string $jwtSecret,
        private readonly ?WebPushService $webPush = null,
    ) {
    }

    /** Token firmado para que un invitado consulte el estado y avisos de SU propia cita. */
    public function issueTrackingToken(int $tenantId, int $appointmentId, int $clientId): string
    {
        $now = time();

        return JWT::encode([
            'typ' => 'appt_track',
            'tid' => $tenantId,
            'aid' => $appointmentId,
            'cid' => $clientId,
            'iat' => $now,
            'exp' => $now + 90 * 24 * 3600,
        ], $this->secret(), 'HS256');
    }

    /**
     * @param list<mixed> $tokens
     * @return list<int> IDs de citas válidos de este tenant
     */
    public function decodeTrackingTokens(int $tenantId, array $tokens): array
    {
        $ids = [];
        foreach (array_slice($tokens, 0, 20) as $token) {
            if (!is_string($token) || $token === '') {
                continue;
            }
            try {
                $payload = (array) JWT::decode($token, new Key($this->secret(), 'HS256'));
                if (($payload['typ'] ?? null) === 'appt_track' && (int) ($payload['tid'] ?? 0) === $tenantId) {
                    $aid = (int) ($payload['aid'] ?? 0);
                    if ($aid > 0) {
                        $ids[$aid] = $aid;
                    }
                }
            } catch (\Throwable) {
                // Token inválido o expirado: se ignora.
            }
        }

        return array_values($ids);
    }

    /** @param array<string, mixed> $appointment */
    public function notifyConfirmed(int $tenantId, array $appointment): void
    {
        $code = sprintf('C-%06d', $appointment['id']);
        $title = '¡Tu cita fue confirmada!';
        $body = sprintf(
            '%s el %s a las %s con %s (Folio %s).',
            $appointment['service_name'],
            $appointment['appointment_date'],
            $appointment['start_time'],
            $appointment['staff_name'],
            $code,
        );
        $this->notifications->createOnce(
            $tenantId,
            (int) $appointment['client_id'],
            (int) $appointment['id'],
            'confirmed',
            $title,
            $body,
        );
        $this->webPush?->sendToClient($tenantId, (int) $appointment['client_id'], [
            'title' => $title,
            'body'  => $body,
            'icon'  => '/pwa-icon-192.png',
            'badge' => '/pwa-icon-192.png',
            'tag'   => 'appt-confirmed-' . $appointment['id'],
            'url'   => '/?open=appointments',
        ]);
    }

    /** @param array<string, mixed> $appointment */
    public function notifyCancelled(int $tenantId, array $appointment): void
    {
        $code = sprintf('C-%06d', $appointment['id']);
        $title = 'Tu cita fue cancelada';
        $body = sprintf(
            'Se canceló %s del %s a las %s (Folio %s).',
            $appointment['service_name'],
            $appointment['appointment_date'],
            $appointment['start_time'],
            $code,
        );
        $this->notifications->createOnce(
            $tenantId,
            (int) $appointment['client_id'],
            (int) $appointment['id'],
            'cancelled',
            $title,
            $body,
        );
        $this->webPush?->sendToClient($tenantId, (int) $appointment['client_id'], [
            'title' => $title,
            'body'  => $body,
            'icon'  => '/pwa-icon-192.png',
            'badge' => '/pwa-icon-192.png',
            'tag'   => 'appt-cancelled-' . $appointment['id'],
            'url'   => '/?open=appointments',
        ]);
    }

    /** @param array<string, mixed> $appointment */
    public function notifyRetouchPaymentDue(int $tenantId, array $appointment, string $dueDateLabel): void
    {
        $code = sprintf('C-%06d', $appointment['id']);
        $this->notifications->createOnce(
            $tenantId,
            (int) $appointment['client_id'],
            (int) $appointment['id'],
            'retouch_payment_due',
            'Retoque por pagar',
            sprintf(
                '¡Hola! Tienes hasta el %s para pagar y terminar de confirmar tu cita de retoque (%s el %s a las %s · Folio %s).',
                $dueDateLabel,
                $appointment['service_name'],
                $appointment['appointment_date'],
                $appointment['start_time'],
                $code,
            ),
        );
    }

    /** @param array<string, mixed> $order */
    public function notifyOrderCreated(int $tenantId, array $order): void
    {
        $code = (string) ($order['order_code'] ?? sprintf('P-%06d', (int) ($order['id'] ?? 0)));
        $clientName = trim((string) ($order['client_name'] ?? 'Cliente'));
        $total = number_format((float) ($order['total_amount'] ?? 0), 2);
        $isDelivery = ($order['pickup_method'] ?? 'branch_pickup') === 'home_delivery';
        $isCash = ($order['payment_method'] ?? '') === 'cash';
        $paymentNote = $isCash
            ? ($isDelivery ? 'Efectivo · Cobrar a domicilio' : 'Efectivo · Cobrar en sucursal')
            : 'Pagado en línea';

        $adminTitle = 'Nuevo pedido ' . $code;
        $adminBody = sprintf(
            '%s · $%s MXN (%s · %s).',
            $clientName,
            $total,
            $isDelivery ? 'Entrega a domicilio' : 'Recoger en sucursal',
            $paymentNote,
        );
        $this->webPush?->sendToAdmins($tenantId, [
            'title' => $adminTitle,
            'body'  => $adminBody,
            'icon'  => '/pwa-icon-192.png',
            'badge' => '/pwa-icon-192.png',
            'tag'   => 'order-new-' . (int) ($order['id'] ?? 0),
            'url'   => '/admin?tab=orders',
        ]);

        $clientId = (int) ($order['client_id'] ?? 0);
        if ($clientId > 0) {
            $clientTitle = $isCash ? '¡Pedido confirmado! · ' . $code : '¡Pago aprobado! · ' . $code;
            $clientBody = $isCash
                ? sprintf(
                    'Tu pedido %s por $%s MXN está confirmado (%s).',
                    $code,
                    $total,
                    $isDelivery ? 'Pagarás en efectivo al recibir' : 'Pagarás en efectivo al recoger en sucursal',
                )
                : sprintf(
                    'Recibimos tu pago de $%s MXN para el pedido %s (%s).',
                    $total,
                    $code,
                    $isDelivery ? 'Entrega a domicilio' : 'Recoger en sucursal',
                );
            $this->webPush?->sendToClient($tenantId, $clientId, [
                'title' => $clientTitle,
                'body'  => $clientBody,
                'icon'  => '/pwa-icon-192.png',
                'badge' => '/pwa-icon-192.png',
                'tag'   => 'order-client-' . (int) ($order['id'] ?? 0),
                'url'   => '/?open=orders',
            ]);
        }
    }

    /** @param array<string, mixed> $appointment */
    public function notifyRescheduled(int $tenantId, array $appointment): void
    {
        $code = sprintf('C-%06d', $appointment['id']);
        $label = !empty($appointment['is_retouch']) ? 'Retoque · ' . $appointment['service_name'] : $appointment['service_name'];
        $title = 'Cita reagendada';
        $body = sprintf(
            'Tu cita (%s) quedó reagendada para el %s a las %s con %s (Folio %s).',
            $label,
            $appointment['appointment_date'],
            $appointment['start_time'],
            $appointment['staff_name'],
            $code,
        );
        $this->notifications->createOnce(
            $tenantId,
            (int) $appointment['client_id'],
            (int) $appointment['id'],
            'rescheduled_' . str_replace('-', '', (string) $appointment['appointment_date']) . '_' . str_replace(':', '', (string) $appointment['start_time']),
            $title,
            $body,
        );
        $this->webPush?->sendToClient($tenantId, (int) $appointment['client_id'], [
            'title' => $title,
            'body'  => $body,
            'icon'  => '/pwa-icon-192.png',
            'badge' => '/pwa-icon-192.png',
            'tag'   => 'appt-rescheduled-' . $appointment['id'],
            'url'   => '/?open=appointments',
        ]);
    }

    /**
     * Genera recordatorios de 2 horas (<=120 min) y 15 minutos (<=15 min)
     * para las citas activas próximas del cliente.
     *
     * @param list<array<string, mixed>> $appointments
     */
    public function syncReminders(int $tenantId, array $appointments): void
    {
        $now = new DateTimeImmutable('now');

        foreach ($appointments as $appt) {
            if (!in_array($appt['status'], ['confirmed', 'pending'], true)) {
                continue;
            }

            $startAt = new DateTimeImmutable("{$appt['appointment_date']} {$appt['start_time']}:00");
            $diffMinutes = ($startAt->getTimestamp() - $now->getTimestamp()) / 60;
            if ($diffMinutes <= 0 || $diffMinutes > 120) {
                continue;
            }

            $code = sprintf('C-%06d', $appt['id']);
            if ($diffMinutes <= 15) {
                $this->notifications->createOnce(
                    $tenantId,
                    (int) $appt['client_id'],
                    (int) $appt['id'],
                    'reminder_15m',
                    'Tu cita comienza en 15 minutos',
                    sprintf('%s hoy a las %s con %s (Folio %s).', $appt['service_name'], $appt['start_time'], $appt['staff_name'], $code),
                );
            } else {
                $this->notifications->createOnce(
                    $tenantId,
                    (int) $appt['client_id'],
                    (int) $appt['id'],
                    'reminder_2h',
                    'Recordatorio: tu cita es en 2 horas',
                    sprintf('%s hoy a las %s con %s (Folio %s).', $appt['service_name'], $appt['start_time'], $appt['staff_name'], $code),
                );
            }
        }
    }

    /**
     * Consulta notificaciones y estado actualizado de citas rastreadas.
     *
     * @param list<mixed> $trackingTokens
     * @return array<string, mixed>
     */
    public function poll(int $tenantId, ?int $clientId, array $trackingTokens = []): array
    {
        $this->appointments->syncTimeStatuses($tenantId);
        $trackedIds = $this->decodeTrackingTokens($tenantId, $trackingTokens);
        $apptsById = [];

        if ($clientId !== null) {
            foreach ($this->appointments->forClient($tenantId, $clientId, 30) as $a) {
                $apptsById[(int) $a['id']] = $a;
            }
        }
        foreach ($trackedIds as $aid) {
            if (!isset($apptsById[$aid])) {
                $found = $this->appointments->find($tenantId, $aid);
                if ($found !== null) {
                    $apptsById[$aid] = $found;
                }
            }
        }

        $this->syncReminders($tenantId, array_values($apptsById));

        $merged = [];
        if ($clientId !== null) {
            foreach ($this->notifications->forClient($tenantId, $clientId, 30) as $n) {
                $merged[$n['id']] = $n;
            }
        }
        if ($trackedIds !== []) {
            foreach ($this->notifications->forAppointments($tenantId, $trackedIds, 30) as $n) {
                $merged[$n['id']] = $n;
            }
        }

        krsort($merged);
        $list = array_slice(array_values($merged), 0, 30);
        $unread = count(array_filter($list, static fn (array $n): bool => !$n['is_read']));

        $trackedSummary = [];
        foreach ($trackedIds as $aid) {
            if (isset($apptsById[$aid])) {
                $a = $apptsById[$aid];
                $trackedSummary[] = [
                    'id'           => (int) $a['id'],
                    'code'         => sprintf('C-%06d', $a['id']),
                    'status'       => $a['status'],
                    'status_label' => AppointmentService::STATUS_LABELS[$a['status']] ?? $a['status'],
                ];
            }
        }

        return [
            'notifications'        => $list,
            'unread_count'         => $unread,
            'tracked_appointments' => $trackedSummary,
        ];
    }

    /**
     * Marca como leídas solo las notificaciones que pertenecen al cliente o sus tokens.
     *
     * @param list<mixed> $trackingTokens
     * @param list<mixed> $ids
     */
    public function markRead(int $tenantId, ?int $clientId, array $trackingTokens, array $ids): void
    {
        $visible = $this->poll($tenantId, $clientId, $trackingTokens)['notifications'];
        $allowed = array_flip(array_column($visible, 'id'));

        $toMark = [];
        foreach ($ids as $id) {
            $intId = (int) $id;
            if (isset($allowed[$intId])) {
                $toMark[] = $intId;
            }
        }

        if ($toMark === [] && $ids === []) {
            $toMark = array_keys($allowed);
        }

        $this->notifications->markReadByIds($tenantId, $toMark);
    }

    private function secret(): string
    {
        $base = $this->jwtSecret !== '' ? $this->jwtSecret : 'citas-client-dev-secret-key';

        return hash('sha256', 'citas-notif-jwt:' . $base);
    }
}
