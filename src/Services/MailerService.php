<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Envío de correos transaccionales HTML (OTP y Bienvenida con acceso directo al Panel Admin).
 * Además guarda una copia auditable en var/mail/ en entornos locales sin SMTP.
 */
final class MailerService
{
    public function __construct(
        private readonly string $fromAddress,
        private readonly string $fromName,
        private readonly string $logPath,
        private readonly bool $isDev = false,
        private readonly string $smtpHost = '',
        private readonly int $smtpPort = 465,
        private readonly string $smtpEncryption = 'ssl',
        private readonly string $smtpUsername = '',
        private readonly string $smtpPassword = '',
    ) {
    }

    public function isSmtpConfigured(): bool
    {
        return $this->smtpHost !== ''
            && $this->smtpUsername !== ''
            && $this->smtpPassword !== ''
            && !str_contains($this->smtpPassword, '<');
    }

    public function sendOtp(string $toEmail, string $ownerName, string $code): void
    {
        $subject = "Tu código de verificación de MiStudio: {$code}";
        $safeName = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:520px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:24px 28px;color:#FAF8F5;">
      <span style="font-size:22px;font-weight:400;">Mi</span><span style="font-size:22px;font-weight:700;color:#C5A880;">Studio</span>
    </div>
    <div style="padding:28px;">
      <h1 style="margin:0 0 12px;font-size:20px;">Hola, {$safeName}</h1>
      <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#4B5563;">Usa este código para confirmar tu correo y continuar con tu suscripción a MiStudio:</p>
      <div style="text-align:center;background:#F3ECE1;border-radius:16px;padding:18px;font-size:32px;font-weight:800;letter-spacing:8px;color:#1E1E1E;">{$safeCode}</div>
      <p style="margin:18px 0 0;font-size:12px;color:#9CA3AF;">Este código expira en 15 minutos. Si no solicitaste este registro, puedes ignorar este mensaje.</p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    public function sendClientPasswordReset(string $toEmail, string $clientName, string $code): void
    {
        $subject = "Código para restablecer tu contraseña en MiStudio: {$code}";
        $safeName = htmlspecialchars($clientName, ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:520px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:24px 28px;color:#FAF8F5;">
      <span style="font-size:22px;font-weight:400;">Mi</span><span style="font-size:22px;font-weight:700;color:#C5A880;">Studio</span>
    </div>
    <div style="padding:28px;">
      <h1 style="margin:0 0 12px;font-size:20px;">Hola, {$safeName}</h1>
      <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#4B5563;">Recibimos una solicitud para restablecer la contraseña de tu cuenta MiStudio. Ingresa este código de 6 dígitos en la pantalla de recuperación:</p>
      <div style="text-align:center;background:#F3ECE1;border-radius:16px;padding:18px;font-size:32px;font-weight:800;letter-spacing:8px;color:#1E1E1E;">{$safeCode}</div>
      <p style="margin:18px 0 0;font-size:12px;color:#9CA3AF;">Este código expira en 15 minutos y solo puede usarse una vez. Si no solicitaste este cambio, puedes ignorar este correo.</p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    public function sendMembershipCancelled(
        string $toEmail,
        string $ownerName,
        string $businessName,
        string $renewUrl = 'https://mistudio.style/?renew=1',
    ): void {
        $subject = "Tu membresía MiStudio de {$businessName} ha sido cancelada";
        $safeOwner = htmlspecialchars($ownerName !== '' ? $ownerName : $businessName, ENT_QUOTES, 'UTF-8');
        $safeBiz = htmlspecialchars($businessName, ENT_QUOTES, 'UTF-8');
        $safeRenew = htmlspecialchars($renewUrl, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:28px;color:#FAF8F5;">
      <span style="font-size:24px;font-weight:400;">Mi</span><span style="font-size:24px;font-weight:700;color:#C5A880;">Studio</span>
      <p style="margin:6px 0 0;font-size:12px;color:#C5A880;letter-spacing:1px;text-transform:uppercase;">Aviso de cancelación</p>
    </div>
    <div style="padding:30px;">
      <h1 style="margin:0 0 12px;font-size:22px;">Hola, {$safeOwner}</h1>
      <p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#4B5563;">
        Te confirmamos que la membresía <strong>MiStudio Plus</strong> de tu estudio <strong>{$safeBiz}</strong> ha sido cancelada y no se realizarán más cobros automáticos.
      </p>
      <p style="margin:0 0 18px;font-size:14px;line-height:1.65;color:#4B5563;">
        Tu Panel Administrativo y tu portal público quedaron deshabilitados, pero <strong>conservamos todos tus datos, servicios, clientes, historial y configuraciones</strong> tal como los dejaste.
      </p>
      <div style="background:#FAF8F5;border:1px solid #E5DFD5;border-radius:16px;padding:16px 18px;font-size:13px;line-height:1.6;color:#4B5563;">
        Si en cualquier momento deseas volver, solo ingresa con tus mismas credenciales y realiza tu nuevo pago para reanudar tu estudio al instante.
      </div>
      <div style="margin:24px 0 12px;text-align:center;">
        <a href="{$safeRenew}" style="display:inline-block;background:#C5A880;color:#1E1E1E;text-decoration:none;font-weight:800;font-size:15px;padding:14px 28px;border-radius:14px;">Reanudar mi membresía</a>
      </div>
      <p style="margin:18px 0 0;font-size:12px;color:#9CA3AF;text-align:center;">
        ¿Tienes dudas? Escríbenos a <a href="mailto:contacto@mistudio.style" style="color:#8C6F47;text-decoration:none;font-weight:700;">contacto@mistudio.style</a>
      </p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    public function sendTrialExpiringSoon(
        string $toEmail,
        string $ownerName,
        string $businessName,
        int $daysLeft,
        string $expiresDateLabel,
        string $renewUrl = 'https://mistudio.style/?renew=1',
    ): void {
        $daysText = $daysLeft <= 0 ? 'hoy' : ($daysLeft === 1 ? 'en 1 día' : "en {$daysLeft} días");
        $subject = "Tu prueba gratuita de MiStudio ({$businessName}) vence {$daysText}";
        $safeOwner = htmlspecialchars($ownerName !== '' ? $ownerName : $businessName, ENT_QUOTES, 'UTF-8');
        $safeBiz = htmlspecialchars($businessName, ENT_QUOTES, 'UTF-8');
        $safeDate = htmlspecialchars($expiresDateLabel, ENT_QUOTES, 'UTF-8');
        $safeRenew = htmlspecialchars($renewUrl, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:28px;color:#FAF8F5;">
      <span style="font-size:24px;font-weight:400;">Mi</span><span style="font-size:24px;font-weight:700;color:#C5A880;">Studio</span>
      <p style="margin:6px 0 0;font-size:12px;color:#C5A880;letter-spacing:1px;text-transform:uppercase;">Recordatorio de periodo de prueba</p>
    </div>
    <div style="padding:30px;">
      <h1 style="margin:0 0 12px;font-size:22px;">Hola, {$safeOwner}</h1>
      <p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#4B5563;">
        Te avisamos que el periodo de prueba (cortesía) de tu estudio <strong>{$safeBiz}</strong> vence <strong>{$daysText}</strong> (el <strong>{$safeDate}</strong>).
      </p>
      <div style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:16px;padding:16px 18px;font-size:13px;line-height:1.6;color:#92400E;">
        <strong>No pierdes ni un día de tu prueba:</strong> si activas tu suscripción <strong>MiStudio Plus</strong> ahora, el tiempo de tu plan pagado comenzará a correr <strong>a partir del día que termina tu cortesía ({$safeDate})</strong>.
      </div>
      <p style="margin:16px 0 0;font-size:13px;line-height:1.6;color:#4B5563;">
        Solo ingresa con tus mismas credenciales y elige tu modalidad (1 Mes, 3 Meses o 1 Año) para mantener tu agenda, citas y tienda activos sin interrupciones.
      </p>
      <div style="margin:24px 0 12px;text-align:center;">
        <a href="{$safeRenew}" style="display:inline-block;background:#C5A880;color:#1E1E1E;text-decoration:none;font-weight:800;font-size:15px;padding:14px 28px;border-radius:14px;">Procesar pago y activar suscripción</a>
      </div>
      <p style="margin:18px 0 0;font-size:12px;color:#9CA3AF;text-align:center;">
        ¿Necesitas ayuda? Escríbenos a <a href="mailto:contacto@mistudio.style" style="color:#8C6F47;text-decoration:none;font-weight:700;">contacto@mistudio.style</a>
      </p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    public function sendWelcomeStudio(
        string $toEmail,
        string $ownerName,
        string $businessName,
        string $adminUrl,
        string $publicUrl,
        ?string $temporaryPassword = null,
        ?string $loginUrl = null,
    ): void {
        $subject = "¡Bienvenido oficial a MiStudio! Tus accesos para {$businessName}";
        $safeOwner = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
        $safeBiz = htmlspecialchars($businessName, ENT_QUOTES, 'UTF-8');
        $safeEmail = htmlspecialchars($toEmail, ENT_QUOTES, 'UTF-8');
        $safeAdmin = htmlspecialchars($loginUrl ?: $adminUrl, ENT_QUOTES, 'UTF-8');
        $safePublic = htmlspecialchars($publicUrl, ENT_QUOTES, 'UTF-8');

        $credsHtml = '';
        if ($temporaryPassword !== null && trim($temporaryPassword) !== '') {
            $safePass = htmlspecialchars(trim($temporaryPassword), ENT_QUOTES, 'UTF-8');
            $credsHtml = <<<HTML
      <div style="margin:18px 0;background:#FFFBEB;border:1px solid #FDE68A;border-radius:16px;padding:18px 20px;">
        <p style="margin:0 0 8px;font-size:12px;font-weight:800;letter-spacing:0.8px;text-transform:uppercase;color:#92400E;">Tus credenciales de acceso</p>
        <p style="margin:0 0 6px;font-size:13px;color:#1E1E1E;"><strong>Correo:</strong> {$safeEmail}</p>
        <p style="margin:0 0 8px;font-size:13px;color:#1E1E1E;"><strong>Contraseña temporal:</strong> <span style="font-family:monospace;font-size:15px;font-weight:800;background:#FFFFFF;padding:3px 8px;border-radius:6px;border:1px solid #F3D19C;">{$safePass}</span></p>
        <p style="margin:0;font-size:11px;color:#92400E;">Por seguridad, te recomendamos cambiar tu contraseña al iniciar sesión.</p>
      </div>
HTML;
        } else {
            $credsHtml = <<<HTML
      <div style="margin:18px 0;background:#FAF8F5;border:1px solid #E5DFD5;border-radius:16px;padding:16px 18px;font-size:13px;color:#4B5563;">
        <p style="margin:0 0 4px;"><strong>Correo de acceso:</strong> {$safeEmail}</p>
        <p style="margin:0;font-size:12px;color:#6B7280;">Ingresa con tu contraseña de MiStudio (si no la recuerdas, puedes restablecerla desde la pantalla de inicio de sesión).</p>
      </div>
HTML;
        }

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:28px;color:#FAF8F5;">
      <span style="font-size:24px;font-weight:400;">Mi</span><span style="font-size:24px;font-weight:700;color:#C5A880;">Studio</span>
      <p style="margin:6px 0 0;font-size:12px;color:#C5A880;letter-spacing:1px;text-transform:uppercase;">Acceso activado</p>
    </div>
    <div style="padding:30px;">
      <h1 style="margin:0 0 12px;font-size:22px;">¡Bienvenido a MiStudio, {$safeOwner}!</h1>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#4B5563;">
        Tu negocio <strong>{$safeBiz}</strong> ya está activo y listo para recibir citas, vender productos y cobrar en línea.
      </p>
      {$credsHtml}
      <div style="margin:24px 0;text-align:center;">
        <a href="{$safeAdmin}" style="display:inline-block;background:#C5A880;color:#1E1E1E;text-decoration:none;font-weight:800;font-size:15px;padding:14px 28px;border-radius:14px;">Entrar a mi Panel Administrativo</a>
      </div>
      <div style="background:#FAF8F5;border:1px solid #E5DFD5;border-radius:16px;padding:16px;font-size:13px;color:#4B5563;">
        <p style="margin:0 0 6px;"><strong>Tu enlace público para clientes:</strong></p>
        <a href="{$safePublic}" style="color:#8C6F47;font-weight:700;word-break:break-all;">{$safePublic}</a>
      </div>
      <p style="margin:22px 0 0;font-size:11px;color:#9CA3AF;">Operado tecnológicamente por Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio).</p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    /**
     * Reenvío de credenciales / recuperación de acceso solicitado desde MiStudio Control.
     */
    public function sendCredentialsReset(
        string $toEmail,
        string $ownerName,
        string $businessName,
        string $loginUrl,
        ?string $temporaryPassword = null,
        ?string $forgotUrl = null,
    ): void {
        $subject = "Tus credenciales de acceso a MiStudio · {$businessName}";
        $safeOwner = htmlspecialchars($ownerName !== '' ? $ownerName : $businessName, ENT_QUOTES, 'UTF-8');
        $safeBiz = htmlspecialchars($businessName, ENT_QUOTES, 'UTF-8');
        $safeEmail = htmlspecialchars($toEmail, ENT_QUOTES, 'UTF-8');
        $safeLogin = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');

        if ($temporaryPassword !== null && trim($temporaryPassword) !== '') {
            $safePass = htmlspecialchars(trim($temporaryPassword), ENT_QUOTES, 'UTF-8');
            $bodyBlock = <<<HTML
      <p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#4B5563;">
        Generamos una nueva contraseña temporal para tu estudio <strong>{$safeBiz}</strong>. Todos tus datos, citas y configuraciones siguen intactos.
      </p>
      <div style="margin:18px 0;background:#FFFBEB;border:1px solid #FDE68A;border-radius:16px;padding:18px 20px;">
        <p style="margin:0 0 8px;font-size:12px;font-weight:800;letter-spacing:0.8px;text-transform:uppercase;color:#92400E;">Nuevas credenciales de acceso</p>
        <p style="margin:0 0 6px;font-size:13px;color:#1E1E1E;"><strong>Correo:</strong> {$safeEmail}</p>
        <p style="margin:0 0 8px;font-size:13px;color:#1E1E1E;"><strong>Contraseña temporal:</strong> <span style="font-family:monospace;font-size:15px;font-weight:800;background:#FFFFFF;padding:3px 8px;border-radius:6px;border:1px solid #F3D19C;">{$safePass}</span></p>
        <p style="margin:0;font-size:11px;color:#92400E;">Te recomendamos cambiar tu contraseña en cuanto inicies sesión.</p>
      </div>
      <div style="margin:24px 0;text-align:center;">
        <a href="{$safeLogin}" style="display:inline-block;background:#C5A880;color:#1E1E1E;text-decoration:none;font-weight:800;font-size:15px;padding:14px 28px;border-radius:14px;">Iniciar sesión en mi panel</a>
      </div>
HTML;
        } else {
            $safeForgot = htmlspecialchars($forgotUrl ?: $loginUrl, ENT_QUOTES, 'UTF-8');
            $bodyBlock = <<<HTML
      <p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#4B5563;">
        Solicitamos el restablecimiento de contraseña para tu estudio <strong>{$safeBiz}</strong>. Tus datos, citas y configuraciones permanecen intactos.
      </p>
      <div style="margin:18px 0;background:#FAF8F5;border:1px solid #E5DFD5;border-radius:16px;padding:16px 18px;font-size:13px;color:#4B5563;">
        <p style="margin:0 0 6px;"><strong>Correo de acceso:</strong> {$safeEmail}</p>
        <p style="margin:0;font-size:12px;color:#6B7280;">Revisa también el correo de recuperación de contraseña de seguridad (ID) o crea tu nueva contraseña desde el enlace de abajo.</p>
      </div>
      <div style="margin:24px 0;text-align:center;">
        <a href="{$safeForgot}" style="display:inline-block;background:#C5A880;color:#1E1E1E;text-decoration:none;font-weight:800;font-size:15px;padding:14px 28px;border-radius:14px;">Restablecer contraseña e ingresar</a>
      </div>
HTML;
        }

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:28px;color:#FAF8F5;">
      <span style="font-size:24px;font-weight:400;">Mi</span><span style="font-size:24px;font-weight:700;color:#C5A880;">Studio</span>
      <p style="margin:6px 0 0;font-size:12px;color:#C5A880;letter-spacing:1px;text-transform:uppercase;">Soporte · Credenciales de acceso</p>
    </div>
    <div style="padding:30px;">
      <h1 style="margin:0 0 12px;font-size:21px;">Hola, {$safeOwner}</h1>
      {$bodyBlock}
      <p style="margin:22px 0 0;font-size:11px;color:#9CA3AF;">Operado tecnológicamente por Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio).</p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    /**
     * Aviso escalonado para suscriptores en modalidad Pago único (5 días antes, 1 día antes o día de vencimiento).
     */
    public function sendRenewalReminder(
        string $toEmail,
        string $ownerName,
        string $businessName,
        int $daysLeft,
        string $expiresDateLabel,
        string $renewUrl,
    ): void {
        if ($daysLeft <= 0) {
            $subject = "Tu membresía de {$businessName} venció hoy — Renueva en 1 clic";
            $headline = 'Tu periodo de MiStudio Plus venció hoy';
            $lead = "El periodo pagado de <strong>{$businessName}</strong> venció el <strong>{$expiresDateLabel}</strong>. Tus datos, citas y configuraciones siguen intactos: renueva en menos de 1 minuto para continuar sin interrupciones.";
            $badge = 'Membresía vencida';
        } elseif ($daysLeft === 1) {
            $subject = "Mañana vence tu membresía de {$businessName} — MiStudio";
            $headline = 'Mañana vence tu periodo de MiStudio Plus';
            $lead = "Tu estudio <strong>{$businessName}</strong> está en modalidad de <strong>Pago único</strong> y vence mañana <strong>{$expiresDateLabel}</strong>. Renueva hoy mismo para evitar pausas en tus citas y tienda en línea.";
            $badge = 'Último día de vigencia';
        } else {
            $subject = "Tu membresía de {$businessName} vence en {$daysLeft} días — MiStudio";
            $headline = "Tu periodo de MiStudio Plus vence en {$daysLeft} días";
            $lead = "Tu estudio <strong>{$businessName}</strong> está en modalidad de <strong>Pago único</strong> y vence el <strong>{$expiresDateLabel}</strong>. Si renuevas antes de esa fecha, tus días nuevos se suman a partir del {$expiresDateLabel} sin perder ni un día.";
            $badge = 'Recordatorio de renovación';
        }

        $safeOwner = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
        $safeRenew = htmlspecialchars($renewUrl, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:28px;color:#FAF8F5;">
      <span style="font-size:24px;font-weight:400;">Mi</span><span style="font-size:24px;font-weight:700;color:#C5A880;">Studio</span>
      <p style="margin:6px 0 0;font-size:12px;color:#C5A880;letter-spacing:1px;text-transform:uppercase;">{$badge}</p>
    </div>
    <div style="padding:30px;">
      <h1 style="margin:0 0 12px;font-size:21px;">{$headline}</h1>
      <p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#4B5563;">Hola <strong>{$safeOwner}</strong>,</p>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#4B5563;">{$lead}</p>
      <p style="margin:0 0 20px;font-size:13px;line-height:1.6;color:#6B7280;">
        Al renovar puedes volver a pagar con <strong>Tarjeta (Pago único)</strong>, <strong>SPEI</strong> o activar <strong>Cargo automático en Mercado Pago</strong> para olvidarte de renovar manualmente.
      </p>
      <div style="margin:24px 0;text-align:center;">
        <a href="{$safeRenew}" style="display:inline-block;background:#C5A880;color:#1E1E1E;text-decoration:none;font-weight:800;font-size:15px;padding:14px 28px;border-radius:14px;">Renovar mi membresía en 1 clic →</a>
      </div>
      <p style="margin:22px 0 0;font-size:11px;color:#9CA3AF;">Operado tecnológicamente por Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio).</p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    /**
     * Código de verificación de 6 dígitos para desvincular Mercado Pago desde "Mi cuenta".
     */
    public function sendMpDisconnectCode(
        string $toEmail,
        string $ownerName,
        string $businessName,
        string $code,
    ): void {
        $subject = "Código de seguridad para desvincular Mercado Pago · {$businessName}";
        $safeOwner = htmlspecialchars($ownerName !== '' ? $ownerName : $businessName, ENT_QUOTES, 'UTF-8');
        $safeBiz = htmlspecialchars($businessName, ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html><html lang="es"><body style="margin:0;padding:24px;background:#FAF8F5;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#1E1E1E;">
  <div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:24px;overflow:hidden;border:1px solid #E5DFD5;">
    <div style="background:#1E1E1E;padding:28px;color:#FAF8F5;">
      <span style="font-size:24px;font-weight:400;">Mi</span><span style="font-size:24px;font-weight:700;color:#C5A880;">Studio</span>
      <p style="margin:6px 0 0;font-size:12px;color:#C5A880;letter-spacing:1px;text-transform:uppercase;">Verificación de seguridad</p>
    </div>
    <div style="padding:30px;">
      <h1 style="margin:0 0 12px;font-size:21px;">Hola, {$safeOwner}</h1>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#4B5563;">
        Recibimos una solicitud para <strong>desvincular la cuenta de Mercado Pago</strong> de tu estudio <strong>{$safeBiz}</strong>. Ingresa el siguiente código en tu panel para confirmar (expira en 15 minutos):
      </p>
      <div style="margin:22px 0;text-align:center;">
        <span style="display:inline-block;background:#FAF8F5;border:2px solid #C5A880;border-radius:16px;padding:14px 30px;font-family:monospace;font-size:28px;font-weight:800;letter-spacing:8px;color:#1E1E1E;">{$safeCode}</span>
      </div>
      <p style="margin:0;font-size:12px;color:#6B7280;">Si tú no solicitaste esta desvinculación, ignora este correo y te recomendamos cambiar tu contraseña.</p>
      <p style="margin:22px 0 0;font-size:11px;color:#9CA3AF;">Operado tecnológicamente por Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio).</p>
    </div>
  </div>
</body></html>
HTML;

        $this->deliver($toEmail, $subject, $html);
    }

    private function deliver(string $to, string $subject, string $html): void
    {
        $to = $this->sanitizeHeader($to);
        $subject = $this->sanitizeHeader($subject);

        if (!is_dir($this->logPath)) {
            @mkdir($this->logPath, 0775, true);
        }
        $safeFile = preg_replace('/[^a-z0-9._-]+/i', '_', $to) ?: 'mail';
        $file = $this->logPath . DIRECTORY_SEPARATOR . date('Ymd_His') . '_' . $safeFile . '.html';
        @file_put_contents($file, "<!-- TO: {$to} | SUBJECT: {$subject} -->\n" . $html);

        if ($this->isSmtpConfigured()) {
            try {
                $this->sendViaSmtp($to, $subject, $html);
                error_log(sprintf('[MailerService SMTP Sent] to=%s subject=%s', $to, $subject));
                return;
            } catch (\Throwable $e) {
                error_log(sprintf(
                    '[MailerService SMTP Error] to=%s host=%s:%d error=%s',
                    $to,
                    $this->smtpHost,
                    $this->smtpPort,
                    $e->getMessage(),
                ));
                return;
            }
        }

        if (!$this->isDev) {
            $headers = implode("\r\n", [
                'MIME-Version: 1.0',
                'Content-type: text/html; charset=UTF-8',
                sprintf('From: %s <%s>', $this->encodeHeader($this->fromName), $this->fromAddress),
            ]);
            @mail($to, $this->encodeHeader($subject), $html, $headers);
        }
    }

    /**
     * Cliente SMTP nativo (SSL 465 / STARTTLS 587) con AUTH LOGIN.
     */
    private function sendViaSmtp(string $to, string $subject, string $html): void
    {
        $encryption = strtolower($this->smtpEncryption);
        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->smtpHost . ':' . $this->smtpPort;

        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false,
                'peer_name'         => $this->smtpHost,
            ],
        ]);

        $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            throw new \RuntimeException("No se pudo conectar a {$remote} ({$errno}): {$errstr}");
        }

        stream_set_timeout($socket, 15);

        try {
            $this->expectSmtp($socket, [220]);

            $heloHost = preg_replace('/[^a-z0-9.-]/i', '', (string) (parse_url('http://' . $this->fromAddress, PHP_URL_HOST) ?: 'mistudio.style'));
            if ($heloHost === '' || str_contains($this->fromAddress, '@')) {
                $parts = explode('@', $this->fromAddress, 2);
                $heloHost = preg_replace('/[^a-z0-9.-]/i', '', $parts[1] ?? 'mistudio.style') ?: 'mistudio.style';
            }

            $this->smtpCommand($socket, "EHLO {$heloHost}", [250]);

            if ($encryption === 'tls' || $encryption === 'starttls') {
                $this->smtpCommand($socket, 'STARTTLS', [220]);
                $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($crypto !== true) {
                    throw new \RuntimeException('Falló la negociación STARTTLS con el servidor SMTP.');
                }
                $this->smtpCommand($socket, "EHLO {$heloHost}", [250]);
            }

            $this->smtpCommand($socket, 'AUTH LOGIN', [334]);
            $this->smtpCommand($socket, base64_encode($this->smtpUsername), [334]);
            $this->smtpCommand($socket, base64_encode($this->smtpPassword), [235]);

            $envelopeFrom = $this->sanitizeHeader($this->fromAddress !== '' ? $this->fromAddress : $this->smtpUsername);
            $this->smtpCommand($socket, "MAIL FROM:<{$envelopeFrom}>", [250]);
            $this->smtpCommand($socket, "RCPT TO:<{$to}>", [250, 251]);
            $this->smtpCommand($socket, 'DATA', [354]);

            $domain = explode('@', $envelopeFrom, 2)[1] ?? 'mistudio.style';
            $messageId = sprintf('<%s.%s@%s>', bin2hex(random_bytes(8)), time(), $domain);

            $headers = [
                'Date: ' . date('r'),
                'Message-ID: ' . $messageId,
                'From: ' . $this->encodeHeader($this->fromName) . " <{$envelopeFrom}>",
                'Reply-To: ' . $envelopeFrom,
                'To: <' . $to . '>',
                'Subject: ' . $this->encodeHeader($subject),
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];

            $payload = implode("\r\n", $headers)
                . "\r\n\r\n"
                . chunk_split(base64_encode($html), 76, "\r\n")
                . "\r\n.\r\n";

            if (@fwrite($socket, $payload) === false) {
                throw new \RuntimeException('No se pudo escribir el cuerpo del correo al socket SMTP.');
            }
            $this->expectSmtp($socket, [250]);

            $this->smtpCommand($socket, 'QUIT', [221, 250]);
        } finally {
            fclose($socket);
        }
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function smtpCommand($socket, string $command, array $expectedCodes): string
    {
        if (@fwrite($socket, $command . "\r\n") === false) {
            throw new \RuntimeException('Error escribiendo comando SMTP.');
        }

        return $this->expectSmtp($socket, $expectedCodes);
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function expectSmtp($socket, array $expectedCodes): string
    {
        $response = '';
        $code = 0;

        while (($line = fgets($socket, 2048)) !== false) {
            $response .= $line;
            if (strlen($line) >= 4 && ctype_digit(substr($line, 0, 3))) {
                $code = (int) substr($line, 0, 3);
                if ($line[3] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }

        if ($response === '') {
            throw new \RuntimeException('Respuesta vacía o timeout del servidor SMTP.');
        }

        if (!in_array($code, $expectedCodes, true)) {
            throw new \RuntimeException(sprintf(
                'Código SMTP inesperado %d (esperado %s): %s',
                $code,
                implode('/', $expectedCodes),
                trim($response),
            ));
        }

        return $response;
    }

    private function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n"], '', $value));
    }

    private function encodeHeader(string $value): string
    {
        $clean = $this->sanitizeHeader($value);
        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    }
}
