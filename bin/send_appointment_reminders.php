#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron de recordatorios anticipados de citas al Admin y Staff (1 hora y 15 min antes).
 *
 * Ejecutar cada minuto en el VPS:
 *   * * * * * /usr/bin/php /var/www/mistudio/bin/send_appointment_reminders.php >> /var/log/mistudio-reminders.log 2>&1
 */

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';

Dotenv\Dotenv::createImmutable(BASE_PATH)->safeLoad();

$builder = new DI\ContainerBuilder();
$builder->addDefinitions(require BASE_PATH . '/src/Config/container.php');
$container = $builder->build();

$settings = $container->get('settings');
date_default_timezone_set((string) ($settings['app']['timezone'] ?? 'America/Mexico_City'));

/** @var PDO $db */
$db = $container->get(PDO::class);
/** @var App\Services\WebPushService $webPush */
$webPush = $container->get(App\Services\WebPushService::class);

if (!$webPush->isConfigured()) {
    echo '[' . date('Y-m-d H:i:s') . "] VAPID no configurado; ejecuta php bin/generate_vapid_keys.php\n";
    exit(0);
}

$now = new DateTimeImmutable('now');
$today = $now->format('Y-m-d');
$tomorrow = $now->modify('+1 day')->format('Y-m-d');

// Citas activas/confirmadas próximas (hoy o madrugada de mañana) que aún tienen pendiente aviso de 1h o 15m
$stmt = $db->prepare(
    "SELECT a.id, a.tenant_id, a.staff_id, a.appointment_date, a.start_time,
            a.admin_notified_1h, a.admin_notified_15m,
            c.name AS client_name, s.name AS service_name,
            t.name AS tenant_name, t.slug AS tenant_slug
     FROM appointments a
     INNER JOIN clients c ON c.tenant_id = a.tenant_id AND c.id = a.client_id
     INNER JOIN services s ON s.tenant_id = a.tenant_id AND s.id = a.service_id
     INNER JOIN tenants t ON t.id = a.tenant_id
     WHERE a.appointment_date IN (:today, :tomorrow)
       AND a.status IN ('confirmed', 'pending')
       AND t.subscription_status IN ('active', 'trial')
       AND (a.admin_notified_1h = 0 OR a.admin_notified_15m = 0)"
);
$stmt->execute(['today' => $today, 'tomorrow' => $tomorrow]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sent1h = 0;
$sent15m = 0;

$mark1h = $db->prepare('UPDATE appointments SET admin_notified_1h = 1 WHERE tenant_id = :tid AND id = :id AND admin_notified_1h = 0');
$mark15m = $db->prepare('UPDATE appointments SET admin_notified_15m = 1 WHERE tenant_id = :tid AND id = :id AND admin_notified_15m = 0');

foreach ($rows as $row) {
    $dateStr = (string) $row['appointment_date'];
    $timeStr = substr((string) $row['start_time'], 0, 5);
    $startAt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "{$dateStr} {$timeStr}");
    if ($startAt === false) {
        continue;
    }

    $minutesUntil = (int) round(($startAt->getTimestamp() - $now->getTimestamp()) / 60);
    if ($minutesUntil < 0 || $minutesUntil > 65) {
        continue;
    }

    $tenantId = (int) $row['tenant_id'];
    $apptId = (int) $row['id'];
    $staffId = $row['staff_id'] !== null ? (int) $row['staff_id'] : null;
    $clientName = (string) $row['client_name'];
    $serviceName = (string) $row['service_name'];

    // Recordatorio 1 hora antes (ventana 55..65 min)
    if ((int) $row['admin_notified_1h'] === 0 && $minutesUntil >= 55 && $minutesUntil <= 65) {
        $mark1h->execute(['tid' => $tenantId, 'id' => $apptId]);
        if ($mark1h->rowCount() > 0) {
            $delivered = $webPush->sendToAdmins(
                $tenantId,
                [
                    'title'              => "Cita en 1 hora · {$timeStr}",
                    'body'               => "Cita en 1 hora · {$timeStr} - {$clientName} ({$serviceName})",
                    'icon'               => '/pwa-icon-192.png',
                    'badge'              => '/pwa-icon-192.png',
                    'tag'                => "appt-1h-{$apptId}",
                    'url'                => '/admin?open=agenda',
                    'requireInteraction' => false,
                ],
                assignedStaffId: $staffId,
                urgency: 'high',
            );
            $sent1h += $delivered;
        }
    }

    // Recordatorio 15 minutos antes (ventana 10..20 min)
    if ((int) $row['admin_notified_15m'] === 0 && $minutesUntil >= 10 && $minutesUntil <= 20) {
        $mark15m->execute(['tid' => $tenantId, 'id' => $apptId]);
        if ($mark15m->rowCount() > 0) {
            $delivered = $webPush->sendToAdmins(
                $tenantId,
                [
                    'title'              => "Cita en 15 min · {$timeStr}",
                    'body'               => "Cita en 15 min · {$timeStr} - {$clientName} ({$serviceName})",
                    'icon'               => '/pwa-icon-192.png',
                    'badge'              => '/pwa-icon-192.png',
                    'tag'                => "appt-15m-{$apptId}",
                    'url'                => '/admin?open=agenda',
                    'requireInteraction' => true,
                ],
                assignedStaffId: $staffId,
                urgency: 'high',
            );
            $sent15m += $delivered;
        }
    }
}

if ($sent1h > 0 || $sent15m > 0) {
    echo '[' . date('Y-m-d H:i:s') . "] Recordatorios push enviados: 1h={$sent1h}, 15m={$sent15m}\n";
}
