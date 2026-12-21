<?php

namespace App\Support\Weather;

use App\Enums\WeatherCondition;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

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
        $effectiveEnd = $endAt instanceof CarbonInterface && $endAt->isAfter($startAt) ? $endAt : $startAt;

        if ($effectiveEnd->isBefore($now)) {
            return [];
        }

        $localNow = $now->copy()->setTimezone($timezone);
        $windowStart = $localNow->copy()->startOfHour();
        $windowEnd = $localNow->copy()->startOfDay()->addDays(self::MAX_FORECAST_DAYS_AHEAD)->endOfDay();

        $hoursByDate = [];

        foreach (SessionHours::hoursByDate($startAt, $endAt, $timezone) as $date => $hours) {
            foreach ($hours as $hourKey) {
                $hour = Date::createFromFormat('Y-m-d\TH:00', $hourKey, $timezone);

                if (! $hour instanceof Carbon || $hour->isBefore($windowStart) || $hour->isAfter($windowEnd)) {
                    continue;
                }

                $hoursByDate[$date][] = $hourKey;
            }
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

        $dayLabel = Date::createFromFormat('Y-m-d', $this->date)?->format('D j M') ?? $this->date;

        return "{$dayLabel}: {$summary}";
    }
}
