<?php

declare(strict_types=1);

namespace App\Support;

/** Conversión entre "HH:MM[:SS]" y minutos desde medianoche. */
final class Time
{
    public const DAY_MINUTES = 1440;

    public static function toMinutes(string $time): int
    {
        $parts = explode(':', $time);

        return ((int) $parts[0]) * 60 + (int) ($parts[1] ?? 0);
    }

    public static function fromMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** "10:00:00" -> "10:00" */
    public static function short(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}
