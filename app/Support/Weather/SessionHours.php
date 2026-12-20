<?php

namespace App\Support\Weather;

use Carbon\CarbonInterface;

final class SessionHours
{
    /**
     * Local hour keys (Y-m-d\TH:00) grouped by local date (Y-m-d) for the whole session.
     *
     * @return array<string, list<string>>
     */
    public static function hoursByDate(
        CarbonInterface $startAt,
        ?CarbonInterface $endAt,
        string $timezone,
    ): array {
        $effectiveEnd = $endAt instanceof CarbonInterface && $endAt->isAfter($startAt) ? $endAt : $startAt;

        $localStart = $startAt->copy()->setTimezone($timezone)->startOfHour();
        $localEnd = $effectiveEnd->copy()->setTimezone($timezone);

        if ($localEnd->minute === 0 && $localEnd->second === 0 && $localEnd->isAfter($localStart)) {
            $localEnd = $localEnd->copy()->subHour();
        } else {
            $localEnd = $localEnd->copy()->startOfHour();
        }

        if ($localEnd->isBefore($localStart)) {
            return [];
        }

        $hoursByDate = [];
        $cursor = $localStart->copy();

        while ($cursor->lessThanOrEqualTo($localEnd)) {
            $hoursByDate[$cursor->format('Y-m-d')][] = $cursor->format('Y-m-d\TH:00');
            $cursor = $cursor->addHour();
        }

        return $hoursByDate;
    }
}
