<?php

namespace App\Support;

/**
 * Whole-minute booking durations and their hours-and-minutes form representation.
 */
final class BookingDuration
{
    public const int MIN = 15;

    public const int MAX = 1440;

    /**
     * @return array{hours: int, minutes: int}
     */
    public static function split(int $minutes): array
    {
        $minutes = max(0, $minutes);

        return [
            'hours' => intdiv($minutes, 60),
            'minutes' => $minutes % 60,
        ];
    }

    public static function combine(int $hours, int $minutes): int
    {
        return max(0, $hours) * 60 + max(0, $minutes);
    }

    public static function isWithinBounds(int $minutes): bool
    {
        return $minutes >= self::MIN && $minutes <= self::MAX;
    }
}
