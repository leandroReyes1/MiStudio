<?php

declare(strict_types=1);

namespace App\Support;

/** Convierte los colores del tenant en variables CSS (sin parpadeo al cargar). */
final class Theme
{
    public static function rgb(string $hex): string
    {
        return implode(' ', self::channels($hex));
    }

    /** Texto legible sobre el color dado (oscuro o blanco), fórmula YIQ. */
    public static function contrast(string $hex): string
    {
        [$r, $g, $b] = self::channels($hex);

        return (($r * 299 + $g * 587 + $b * 114) / 1000) >= 150 ? '17 24 39' : '255 255 255';
    }

    /** @param array<string, mixed> $tenant */
    public static function cssVars(array $tenant): string
    {
        $primary = (string) ($tenant['primary_color'] ?? '#111827');
        $secondary = (string) ($tenant['secondary_color'] ?? '#F3F4F6');

        return sprintf(
            '--brand: %s; --brand-contrast: %s; --soft: %s; --soft-contrast: %s;',
            self::rgb($primary),
            self::contrast($primary),
            self::rgb($secondary),
            self::contrast($secondary),
        );
    }

    /**
     * Variables CSS para modo nocturno: si el color principal es muy oscuro (ej. #000000),
     * se invierte a un acento claro legible; los colores vivos se conservan tal cual.
     *
     * @param array<string, mixed> $tenant
     */
    public static function darkCssVars(array $tenant): string
    {
        $primary = (string) ($tenant['primary_color'] ?? '#111827');
        [$r, $g, $b] = self::channels($primary);
        $luma = ($r * 299 + $g * 587 + $b * 114) / 1000;

        $darkBrand = $luma < 55 ? '248 250 252' : self::rgb($primary);
        $darkContrast = $luma < 55 ? '15 23 42' : self::contrast($primary);

        return sprintf(
            '--brand: %s; --brand-contrast: %s; --soft: 30 41 59; --soft-contrast: 241 245 249;',
            $darkBrand,
            $darkContrast,
        );
    }

    /** @return array{0:int,1:int,2:int} */
    private static function channels(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            $hex = '111827';
        }

        return array_map('hexdec', str_split($hex, 2));
    }
}
