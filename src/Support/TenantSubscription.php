<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;

/**
 * Fuente única de verdad para evaluar si la suscripción de un estudio está activa,
 * suspendida manualmente desde MiStudio Control o vencida por falta de pago.
 */
final class TenantSubscription
{
    /** Días de gracia tras la fecha de corte para suscripciones pagadas (Automático y Pago único). */
    public const GRACE_PERIOD_DAYS = 3;

    /** Días de gracia tras vencer los días de prueba gratuita (ambos métodos de pago). */
    public const TRIAL_GRACE_DAYS = 2;

    /**
     * @param array<string, mixed> $tenant
     * @return array{
     *     allowed: bool,
     *     reason: 'ok'|'suspended'|'expired',
     *     status: string,
     *     expires_at: string|null,
     *     in_grace_period: bool,
     *     grace_days_left: int|null
     * }
     */
    public static function evaluate(array $tenant, ?DateTimeImmutable $now = null): array
    {
        $status = strtolower(trim((string) ($tenant['subscription_status'] ?? 'active')));
        $isCourtesy = $status === 'courtesy' || !empty($tenant['is_courtesy']);
        $expiresAt = !empty($tenant['subscription_expires_at'])
            ? (string) $tenant['subscription_expires_at']
            : (!empty($tenant['subscription_renews_at']) ? (string) $tenant['subscription_renews_at'] : null);

        if ($status === 'suspended') {
            return [
                'allowed'         => false,
                'reason'          => 'suspended',
                'status'          => $status,
                'expires_at'      => $expiresAt,
                'in_grace_period' => false,
                'grace_days_left' => null,
            ];
        }

        if (!in_array($status, ['active', 'courtesy'], true)) {
            return [
                'allowed'         => false,
                'reason'          => 'expired',
                'status'          => $status,
                'expires_at'      => $expiresAt,
                'in_grace_period' => false,
                'grace_days_left' => null,
            ];
        }

        if ($expiresAt !== null && trim($expiresAt) !== '') {
            try {
                $expDt = new DateTimeImmutable($expiresAt);
                $refNow = $now ?? new DateTimeImmutable('now');
                if ($expDt < $refNow) {
                    $graceDays = $isCourtesy ? self::TRIAL_GRACE_DAYS : ($status === 'active' ? self::GRACE_PERIOD_DAYS : 0);
                    if ($graceDays > 0) {
                        $graceCutoff = $expDt->modify("+{$graceDays} days");
                        if ($refNow <= $graceCutoff) {
                            $todayMid = new DateTimeImmutable($refNow->format('Y-m-d') . ' 00:00:00');
                            $cutMid = new DateTimeImmutable($graceCutoff->format('Y-m-d') . ' 00:00:00');
                            $graceLeft = max(0, (int) $todayMid->diff($cutMid)->format('%r%a'));

                            return [
                                'allowed'         => true,
                                'reason'          => 'ok',
                                'status'          => $status,
                                'expires_at'      => $expiresAt,
                                'in_grace_period' => true,
                                'grace_days_left' => $graceLeft,
                            ];
                        }
                    }

                    return [
                        'allowed'         => false,
                        'reason'          => 'expired',
                        'status'          => $status,
                        'expires_at'      => $expiresAt,
                        'in_grace_period' => false,
                        'grace_days_left' => 0,
                    ];
                }
            } catch (\Throwable) {
                // Fecha malformada: no bloquea inesperadamente
            }
        }

        return [
            'allowed'         => true,
            'reason'          => 'ok',
            'status'          => $status,
            'expires_at'      => $expiresAt,
            'in_grace_period' => false,
            'grace_days_left' => null,
        ];
    }

    /**
     * Renderiza la pantalla HTML de bloqueo diferenciada:
     *  - audience = 'admin': muestra aviso claro al dueño (contactar soporte + correo si fue suspendido,
     *    o renovar plan si venció / falta de pago).
     *  - audience = 'portal': muestra aviso limpio al cliente visitante de que el estudio no está disponible.
     *
     * @param array<string, mixed> $tenant
     */
    public static function renderBlockedHtml(
        array $tenant,
        string $reason,
        string $audience = 'portal',
        string $supportEmail = 'contacto@mistudio.style',
        string $renewUrl = 'https://mistudio.style/?renew=1',
    ): string {
        $studioName = htmlspecialchars((string) ($tenant['name'] ?? 'Este estudio'), ENT_QUOTES, 'UTF-8');
        $studioSlug = htmlspecialchars((string) ($tenant['slug'] ?? ''), ENT_QUOTES, 'UTF-8');
        $safeSupport = htmlspecialchars($supportEmail, ENT_QUOTES, 'UTF-8');
        $safeRenew = htmlspecialchars($renewUrl, ENT_QUOTES, 'UTF-8');

        if ($audience === 'admin') {
            if ($reason === 'suspended') {
                $pageTitle = "Cuenta suspendida · {$studioName}";
                $badge = 'Cuenta suspendida';
                $badgeStyle = 'background:rgba(244,63,94,.14);border:1px solid rgba(244,63,94,.35);color:#FDA4AF;';
                $heading = 'Tu panel se encuentra suspendido';
                $body = "El acceso al panel administrativo y al portal público de <strong>{$studioName}</strong> fue suspendido temporalmente por el equipo de MiStudio. Para revisar el motivo o reactivar tu cuenta, comunícate con soporte:";
                $mailtoSubject = rawurlencode("Reactivación de cuenta · {$tenant['name']} ({$tenant['slug']})");
                $actions = <<<HTML
      <div class="support-box">
        <span class="support-label">Correo de soporte</span>
        <a class="support-email" href="mailto:{$safeSupport}?subject={$mailtoSubject}">{$safeSupport}</a>
      </div>
      <div class="actions">
        <a class="btn-primary" href="mailto:{$safeSupport}?subject={$mailtoSubject}">Escribir a soporte</a>
        <a class="btn-secondary" href="/login">Volver a iniciar sesión</a>
      </div>
HTML;
            } else {
                $pageTitle = "Renueva tu suscripción · {$studioName}";
                $badge = 'Suscripción vencida';
                $badgeStyle = 'background:rgba(245,158,11,.14);border:1px solid rgba(245,158,11,.35);color:#FCD34D;';
                $heading = 'Renueva tu suscripción para continuar';
                $body = "El periodo de suscripción de <strong>{$studioName}</strong> ha finalizado o tiene un pago pendiente. Mientras tanto, tu panel administrativo y tu portal público permanecen inactivos.";
                $mailtoSubject = rawurlencode("Renovación de suscripción · {$tenant['name']} ({$tenant['slug']})");
                $actions = <<<HTML
      <div class="actions">
        <a class="btn-primary" href="{$safeRenew}" target="_blank" rel="noopener noreferrer">Renovar mi plan ↗</a>
        <a class="btn-secondary" href="/login">Volver a iniciar sesión</a>
      </div>
HTML;
            }
        } else {
            $pageTitle = "{$studioName} · Negocio suspendido";
            $badge = 'Negocio suspendido';
            $badgeStyle = 'background:rgba(197,168,128,.12);border:1px solid rgba(197,168,128,.32);color:#E2CBA6;';
            $heading = "{$studioName} se encuentra suspendido";
            $body = 'El portal y el acceso de clientes de este estudio están suspendidos temporalmente. Si otro negocio te comparte su enlace activo de MiStudio, podrás entrar y usar tu misma cuenta con normalidad.';
            $actions = <<<HTML
      <div class="actions">
        <a class="btn-secondary" href="https://mistudio.style" target="_blank" rel="noopener noreferrer">Conocer MiStudio ↗</a>
      </div>
HTML;
        }

        return <<<HTML
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$pageTitle}</title>
  <style>
    *{box-sizing:border-box;}
    body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0E0E11;color:#F5F5F7;font-family:Inter,system-ui,-apple-system,sans-serif;padding:20px;}
    .card{max-width:460px;width:100%;background:#16161B;border:1px solid rgba(255,255,255,.1);border-radius:26px;padding:30px 26px;text-align:center;box-shadow:0 24px 64px rgba(0,0,0,.5);}
    .badge{display:inline-flex;align-items:center;gap:6px;padding:6px 13px;border-radius:999px;font-size:12px;font-weight:700;letter-spacing:.02em;margin-bottom:16px;{$badgeStyle}}
    h1{margin:0 0 12px;font-size:22px;line-height:1.28;color:#FFFFFF;}
    p{margin:0;color:#A1A1AA;font-size:14px;line-height:1.65;}
    p strong{color:#F4F4F5;}
    .support-box{margin-top:20px;padding:14px 16px;border-radius:16px;background:#0E0E11;border:1px solid rgba(197,168,128,.28);display:flex;flex-direction:column;gap:4px;}
    .support-label{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:#A1A1AA;font-weight:600;}
    .support-email{color:#E8D5B7;font-size:15px;font-weight:700;text-decoration:none;word-break:break-all;}
    .support-email:hover{text-decoration:underline;}
    .actions{margin-top:22px;display:flex;flex-direction:column;gap:10px;}
    .btn-primary{display:block;padding:12px 18px;border-radius:14px;background:#C5A880;color:#111113;font-weight:700;font-size:14px;text-decoration:none;}
    .btn-primary:hover{background:#D2B894;}
    .btn-secondary{display:block;padding:11px 18px;border-radius:14px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#D4D4D8;font-weight:600;font-size:13px;text-decoration:none;}
    .btn-secondary:hover{background:rgba(255,255,255,.1);}
    .meta{margin-top:18px;font-size:11px;color:#52525B;}
  </style>
</head>
<body>
  <main class="card">
    <span class="badge">{$badge}</span>
    <h1>{$heading}</h1>
    <p>{$body}</p>
    {$actions}
    <div class="meta">Estudio: {$studioSlug}</div>
  </main>
</body>
</html>
HTML;
    }
}
