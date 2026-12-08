<?php

declare(strict_types=1);

/**
 * Script CLI / Cron diario para enviar recordatorios escalonados por correo a estudios
 * en modalidad Pago único (sin cargo automático MP):
 *  - 5 días antes de vencer (renewal_notice_5d_sent_at)
 *  - 1 día antes de vencer  (renewal_notice_1d_sent_at)
 *  - Día del vencimiento    (renewal_notice_0d_sent_at)
 *
 * Uso en VPS (crontab -e):
 *   0 9 * * * /usr/bin/php /var/www/mistudio/bin/send_renewal_reminders.php >> /var/log/mistudio-renewal-reminders.log 2>&1
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
if (is_file($root . '/.env')) {
    Dotenv\Dotenv::createImmutable($root)->safeLoad();
}

$builder = new DI\ContainerBuilder();
$builder->addDefinitions(require $root . '/src/Config/container.php');
$container = $builder->build();

/** @var App\Repositories\TenantRepository $tenants */
$tenants = $container->get(App\Repositories\TenantRepository::class);
/** @var App\Services\MailerService $mailer */
$mailer = $container->get(App\Services\MailerService::class);

$candidates = $tenants->listOneTimeExpiringTenants();
$now = new DateTimeImmutable('now');
$todayMid = new DateTimeImmutable($now->format('Y-m-d') . ' 00:00:00');
$sent = 0;

foreach ($candidates as $tenant) {
    $email = trim((string) ($tenant['owner_email'] ?? ''));
    $expiresRaw = trim((string) ($tenant['subscription_expires_at'] ?? ''));
    if ($email === '' || $expiresRaw === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        continue;
    }

    try {
        $exp = new DateTimeImmutable($expiresRaw);
        $expMid = new DateTimeImmutable($exp->format('Y-m-d') . ' 00:00:00');
        $daysLeft = (int) $todayMid->diff($expMid)->format('%r%a');

        $stage = null;
        if ($daysLeft <= 0 && empty($tenant['renewal_notice_0d_sent_at'])) {
            $stage = '0d';
        } elseif ($daysLeft === 1 && empty($tenant['renewal_notice_1d_sent_at'])) {
            $stage = '1d';
        } elseif ($daysLeft >= 2 && $daysLeft <= 5 && empty($tenant['renewal_notice_5d_sent_at'])) {
            $stage = '5d';
        }

        if ($stage === null) {
            continue;
        }

        $renewUrl = 'https://mistudio.style/?renew=1&email=' . rawurlencode($email);
        $mailer->sendRenewalReminder(
            $email,
            (string) ($tenant['owner_name'] ?: $tenant['name']),
            (string) $tenant['name'],
            max(0, $daysLeft),
            $exp->format('d/m/Y'),
            $renewUrl,
        );
        $tenants->markRenewalReminderSent((int) $tenant['id'], $stage);
        $sent++;
        echo sprintf(
            "[%s] Aviso renovación [%s] enviado a %s (%s) - vence %s (%d día(s))\n",
            date('Y-m-d H:i:s'),
            $stage,
            $email,
            $tenant['slug'],
            $exp->format('d/m/Y'),
            $daysLeft,
        );
    } catch (Throwable $e) {
        fwrite(STDERR, sprintf("[%s] Error enviando renovación a %s: %s\n", date('Y-m-d H:i:s'), $email, $e->getMessage()));
    }
}

echo sprintf("[%s] Total recordatorios de renovación enviados: %d\n", date('Y-m-d H:i:s'), $sent);
