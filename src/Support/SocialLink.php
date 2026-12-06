<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normalización compartida de links de redes sociales y validación de rutas de archivos locales.
 */
final class SocialLink
{
    /** Redes sociales: campo => URL de perfil a partir del @usuario. */
    public const PROFILES = [
        'instagram_url' => 'https://instagram.com/%s',
        'facebook_url'  => 'https://facebook.com/%s',
        'tiktok_url'    => 'https://www.tiktok.com/@%s',
        'x_url'         => 'https://x.com/%s',
        'threads_url'   => 'https://www.threads.net/@%s',
    ];

    /**
     * Normaliza un link de red social o de mapa. Acepta:
     *   - "@usuario" o "usuario"    -> perfil completo (si la red lo permite)
     *   - "instagram.com/usuario"   -> se le antepone https://
     *   - "https://..."             -> tal cual
     * Vacío o null limpia el campo.
     *
     * @param array<string, mixed> $data
     */
    public static function normalize(Validator $v, array $data, string $field, ?string $profileUrl = null): ?string
    {
        $value = trim((string) ($data[$field] ?? ''));
        if ($value === '') {
            return null;
        }

        if ($profileUrl !== null && preg_match('/^@?([A-Za-z0-9._-]{1,60})$/', $value, $m) && !preg_match('/\.(com|net|org|app|mx|me|gl)$/i', $value)) {
            $value = sprintf($profileUrl, $m[1]);
        } elseif (!preg_match('#^https?://#i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }

        $host = (string) parse_url($value, PHP_URL_HOST);
        if (filter_var($value, FILTER_VALIDATE_URL) === false || !str_contains($host, '.') || mb_strlen($value) > 255) {
            $v->addError($field, $profileUrl !== null
                ? 'Escribe tu usuario (@usuario) o el link completo del perfil.'
                : 'Pega un link válido (ej. https://maps.app.goo.gl/...).');

            return null;
        }

        return $value;
    }

    /** Acepta una imagen subida al propio servidor (/uploads/tenants/{id}/archivo.ext). */
    public static function isLocalUpload(mixed $value): bool
    {
        return is_string($value) && preg_match('#^(/[A-Za-z0-9._-]+)*/uploads/tenants/\d+/[A-Za-z0-9._-]+$#', $value) === 1;
    }
}
