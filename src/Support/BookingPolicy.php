<?php

declare(strict_types=1);

namespace App\Support;

/** Reglas globales de reserva (configurables vía .env). */
final class BookingPolicy
{
    public function __construct(
        public readonly int $slotInterval = 15,
        public readonly int $minNoticeMinutes = 30,
        public readonly int $maxDaysAhead = 60,
        public readonly string $countryCode = '52',
        public readonly string $currency = 'MXN',
        public readonly string $timezone = 'America/Mexico_City',
    ) {
    }
}
