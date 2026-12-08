<?php

declare(strict_types=1);

/**
 * Script CLI / Cron diario para enviar avisos por correo a estudios en cortesía/prueba
 * cuyos días de prueba vencen en los próximos 3 días (aunque no hayan entrado al panel).
 *
 * Uso en VPS (crontab -e):
 *   0 9 * * * /usr/bin/php /var/www/mistudio/bin/send_trial_reminders.php >> /var/log/mistudio-trial-reminders.log 2>&1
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

$expiring = $tenants->listExpiringCourtesyTrials(3);
$sent = 0;

foreach ($expiring as $tenant) {
    $email = trim((string) ($tenant['owner_email'] ?? ''));
    $expiresRaw = trim((string) ($tenant['subscription_expires_at'] ?? ''));
    if ($email === '' || $expiresRaw === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        continue;
    }

    try {
        $exp = new DateTimeImmutable($expiresRaw);
        $now = new DateTimeImmutable('now');
        $daysLeft = max(0, (int) ceil(($exp->getTimestamp() - $now->getTimestamp()) / 86400));
        $renewUrl = 'https://mistudio.style/?renew=1&email=' . rawurlencode($email);

        $mailer->sendTrialExpiringSoon(
            $email,
            (string) ($tenant['owner_name'] ?: $tenant['name']),
            (string) $tenant['name'],
            $daysLeft,
            $exp->format('d/m/Y'),
            $renewUrl,
        );
        $tenants->markTrialReminderSent((int) $tenant['id']);
        $sent++;
        echo sprintf("[%s] Aviso enviado a %s (%s) - vence %s (%d día(s))\n", date('Y-m-d H:i:s'), $email, $tenant['slug'], $exp->format('d/m/Y'), $daysLeft);
    } catch (Throwable $e) {
        fwrite(STDERR, sprintf("[%s] Error enviando a %s: %s\n", date('Y-m-d H:i:s'), $email, $e->getMessage()));
    }
}

echo sprintf("[%s] Total avisos de fin de prueba enviados: %d\n", date('Y-m-d H:i:s'), $sent);
