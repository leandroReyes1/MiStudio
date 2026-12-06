<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normaliza teléfonos a solo dígitos con lada internacional (formato wa.me).
 * "55 1234 5678" -> "525512345678"
 */
final class Phone
{
    public static function normalize(string $raw, string $countryCode = '52'): ?string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digits) === 10) {
            $digits = $countryCode . $digits;
        }

        // Formato antiguo de móviles en México (52 1 + 10 dígitos).
        if ($countryCode === '52' && strlen($digits) === 13 && str_starts_with($digits, '521')) {
            $digits = '52' . substr($digits, 3);
        }

        $length = strlen($digits);

        return ($length >= 11 && $length <= 15) ? $digits : null;
    }
}
