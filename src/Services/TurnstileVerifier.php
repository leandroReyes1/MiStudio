<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ValidationException;

/**
 * Verificación server-side de Cloudflare Turnstile anti-bot.
 * Se activa automáticamente cuando TURNSTILE_SITE_KEY y TURNSTILE_SECRET_KEY están definidos en .env.
 */
final class TurnstileVerifier
{
    public function __construct(
        private readonly string $siteKey = '',
        private readonly string $secretKey = '',
    ) {
    }

    public function isEnabled(): bool
    {
        return trim($this->siteKey) !== '' && trim($this->secretKey) !== '';
    }

    public function siteKey(): string
    {
        return trim($this->siteKey);
    }

    public function assertValid(?string $token, ?string $remoteIp = null): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $clean = trim((string) $token);
        if ($clean === '') {
            throw new ValidationException([
                'turnstile_token' => 'Completa la verificación de seguridad anti-bot antes de continuar.',
            ]);
        }

        $payload = [
            'secret'   => trim($this->secretKey),
            'response' => $clean,
        ];
        if ($remoteIp !== null && $remoteIp !== '' && $remoteIp !== 'unknown') {
            $payload['remoteip'] = $remoteIp;
        }

        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        if ($ch === false) {
            throw new ValidationException([
                'turnstile_token' => 'No se pudo validar la verificación anti-bot en este momento. Intenta de nuevo.',
            ]);
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($decoded) || empty($decoded['success'])) {
            throw new ValidationException([
                'turnstile_token' => 'La verificación anti-bot expiró o no es válida. Vuelve a intentarlo.',
            ]);
        }
    }
}
