<?php

declare(strict_types=1);

/**
 * Script CLI / Cron diario para enviar recordatorios escalonados por correo:
 *  - 5 días antes de vencer / fin de prueba (solo correo)
 *  - 3 días antes de vencer / fin de prueba (solo correo)
 *  - 1 día antes de vencer / fin de prueba  (correo + banner breve en panel)
 * Y suspender automáticamente cuentas pasados sus días de cortesía:
 *  - 3 días de gracia en suscripciones pagadas (Automático y Pago único)
 *  - 2 días de gracia al terminar el periodo de prueba (ambos métodos)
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
        if ($daysLeft <= 1 && $daysLeft >= 0 && empty($tenant['renewal_notice_1d_sent_at'])) {
            $stage = '1d';
        } elseif ($daysLeft >= 2 && $daysLeft <= 3 && empty($tenant['renewal_notice_0d_sent_at'])) {
            $stage = '3d';
        } elseif ($daysLeft >= 4 && $daysLeft <= 5 && empty($tenant['renewal_notice_5d_sent_at'])) {
            $stage = '5d';
        }

        if ($stage === null) {
            continue;
        }

        $renewUrl = 'https://mistudio.style/?renew=1&email=' . rawurlencode($email);
        $isTrial = ((string) ($tenant['subscription_status'] ?? '') === 'courtesy') || !empty($tenant['is_courtesy']);
        if ($isTrial) {
            $mailer->sendTrialExpiringSoon(
                $email,
                (string) ($tenant['owner_name'] ?: $tenant['name']),
                (string) $tenant['name'],
                max(0, $daysLeft),
                $exp->format('d/m/Y'),
                $renewUrl,
            );
        } else {
            $mailer->sendRenewalReminder(
                $email,
                (string) ($tenant['owner_name'] ?: $tenant['name']),
                (string) $tenant['name'],
                max(0, $daysLeft),
                $exp->format('d/m/Y'),
                $renewUrl,
            );
        }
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

// =========================================================================
// Fase 2: Suspensión automática tras superar los 5 días de gracia (Automático y Pago único)
// =========================================================================
/** @var App\Services\OnboardingService $onboarding */
$onboarding = $container->get(App\Services\OnboardingService::class);
/** @var App\Services\MercadoPagoClient $mpClient */
$mpClient = $container->get(App\Services\MercadoPagoClient::class);

$overdue = array_merge(
    $tenants->listOverduePastGrace(App\Support\TenantSubscription::GRACE_PERIOD_DAYS),
    $tenants->listOverdueTrialsPastGrace(App\Support\TenantSubscription::TRIAL_GRACE_DAYS),
);
$seenIds = [];
$suspended = 0;

foreach ($overdue as $tenant) {
    $tid = (int) $tenant['id'];
    if (isset($seenIds[$tid])) {
        continue;
    }
    $seenIds[$tid] = true;
    try {
        $preapprovalId = $tenants->findLatestPreapprovalId($tid);
        if ($preapprovalId !== null && $preapprovalId !== '') {
            try {
                $mpClient->pausePreapproval($preapprovalId);
            } catch (Throwable $mpErr) {
                fwrite(STDERR, sprintf("[%s] Aviso pausando MP preapproval %s (%s): %s\n", date('Y-m-d H:i:s'), $preapprovalId, $tenant['slug'], $mpErr->getMessage()));
            }
        }

        $onboarding->setTenantSubscriptionStatus(
            $tid,
            'suspended',
            !empty($tenant['subscription_expires_at']) ? (string) $tenant['subscription_expires_at'] : null,
        );
        $suspended++;
        $isTrial = ((string) ($tenant['subscription_status'] ?? '') === 'courtesy') || !empty($tenant['is_courtesy']);
        echo sprintf(
            "[%s] Cuenta suspendida automáticamente (%s sin pago): %s (vencio %s)\n",
            date('Y-m-d H:i:s'),
            $isTrial ? ('prueba +' . App\Support\TenantSubscription::TRIAL_GRACE_DAYS . 'd') : ('plan +' . App\Support\TenantSubscription::GRACE_PERIOD_DAYS . 'd'),
            $tenant['slug'],
            (string) ($tenant['subscription_expires_at'] ?? '—'),
        );
    } catch (Throwable $e) {
        fwrite(STDERR, sprintf("[%s] Error suspendiendo %s: %s\n", date('Y-m-d H:i:s'), $tenant['slug'], $e->getMessage()));
    }
}

echo sprintf("[%s] Total cuentas suspendidas automáticamente: %d\n", date('Y-m-d H:i:s'), $suspended);
