<?php

namespace App\Support\Weather;

use App\Enums\WeatherCondition;
use Carbon\Carbon;
use Carbon\CarbonInterface;

final readonly class DailyForecast
{
    public const int MAX_FORECAST_DAYS_AHEAD = 10;

    public function __construct(
        public string $date,
        public WeatherCondition $condition,
        public int $minTempC,
        public int $maxTempC,
        public ?int $rainChance = null,
    ) {}

    /**
     * Return local hour keys (Y-m-d\TH:00) grouped by local date (Y-m-d)
     * covering the booking's actual hours within today through +10 days.
     *
     * @return array<string, list<string>>
     */
    public static function eligibleHoursByDate(
        CarbonInterface $startAt,
        ?CarbonInterface $endAt,
        CarbonInterface $now,
        string $timezone,
    ): array {
        $effectiveEnd = $endAt !== null && $endAt->isAfter($startAt) ? $endAt : $startAt;

        if ($effectiveEnd->isBefore($now)) {
            return [];
        }

        $localNow = $now->copy()->setTimezone($timezone);
        $windowStart = $localNow->copy()->startOfHour();
        $windowEnd = $localNow->copy()->startOfDay()->addDays(self::MAX_FORECAST_DAYS_AHEAD)->endOfDay();

        $localStart = $startAt->copy()->setTimezone($timezone)->startOfHour();
        $localEnd = $effectiveEnd->copy()->setTimezone($timezone);

        if ($localEnd->minute === 0 && $localEnd->second === 0 && $localEnd->isAfter($localStart)) {
            $localEnd = $localEnd->copy()->subHour();
        } else {
            $localEnd = $localEnd->copy()->startOfHour();
        }

        if ($localStart->isAfter($windowEnd) || $localEnd->isBefore($windowStart)) {
            return [];
        }

        $cursor = $localStart->isBefore($windowStart) ? $windowStart->copy() : $localStart->copy();
        $last = $localEnd->isAfter($windowEnd) ? $windowEnd->copy()->startOfHour() : $localEnd->copy();

        $hoursByDate = [];

        while ($cursor->lessThanOrEqualTo($last)) {
            $hoursByDate[$cursor->format('Y-m-d')][] = $cursor->format('Y-m-d\TH:00');
            $cursor->addHour();
        }

        return $hoursByDate;
    }

    public function summary(bool $includeDayLabel = false): string
    {
        $temp = $this->minTempC === $this->maxTempC
            ? "{$this->minTempC} °C"
            : "{$this->minTempC}–{$this->maxTempC} °C";

        $parts = [
            $this->condition->label(),
            $temp,
        ];

        if ($this->rainChance !== null) {
            $parts[] = "{$this->rainChance}% rain";
        }

        $summary = implode(' · ', $parts);

        if (! $includeDayLabel) {
            return $summary;
        }

        $dayLabel = Carbon::createFromFormat('Y-m-d', $this->date)?->format('D j M') ?? $this->date;

        return "{$dayLabel}: {$summary}";
    }
}
