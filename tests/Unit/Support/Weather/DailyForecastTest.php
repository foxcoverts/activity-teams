<?php

namespace Tests\Unit\Support\Weather;

use App\Enums\WeatherCondition;
use App\Support\Weather\DailyForecast;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class DailyForecastTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_eligible_hours_returns_empty_for_past_bookings(): void
    {
        $now = Carbon::parse('2026-06-10 12:00:00', 'Europe/London');

        $hours = DailyForecast::eligibleHoursByDate(
            startAt: Carbon::parse('2026-06-10 09:00:00', 'Europe/London'),
            endAt: Carbon::parse('2026-06-10 11:00:00', 'Europe/London'),
            now: $now,
            timezone: 'Europe/London',
        );

        $this->assertSame([], $hours);
    }

    public function test_eligible_hours_slices_booking_hours_within_ten_days(): void
    {
        $now = Carbon::parse('2026-06-10 12:00:00', 'Europe/London');

        $today = DailyForecast::eligibleHoursByDate(
            startAt: Carbon::parse('2026-06-10 14:00:00', 'Europe/London'),
            endAt: Carbon::parse('2026-06-10 17:00:00', 'Europe/London'),
            now: $now,
            timezone: 'Europe/London',
        );
        $this->assertSame([
            '2026-06-10' => ['2026-06-10T14:00', '2026-06-10T15:00', '2026-06-10T16:00'],
        ], $today);

        $dayTen = DailyForecast::eligibleHoursByDate(
            startAt: Carbon::parse('2026-06-20 10:00:00', 'Europe/London'),
            endAt: Carbon::parse('2026-06-20 12:00:00', 'Europe/London'),
            now: $now,
            timezone: 'Europe/London',
        );
        $this->assertSame([
            '2026-06-20' => ['2026-06-20T10:00', '2026-06-20T11:00'],
        ], $dayTen);

        $dayEleven = DailyForecast::eligibleHoursByDate(
            startAt: Carbon::parse('2026-06-21 10:00:00', 'Europe/London'),
            endAt: Carbon::parse('2026-06-21 12:00:00', 'Europe/London'),
            now: $now,
            timezone: 'Europe/London',
        );
        $this->assertSame([], $dayEleven);
    }

    public function test_eligible_hours_groups_multi_day_booking_and_clamps_to_window(): void
    {
        $now = Carbon::parse('2026-06-10 12:00:00', 'Europe/London');

        $hours = DailyForecast::eligibleHoursByDate(
            startAt: Carbon::parse('2026-06-19 22:00:00', 'Europe/London'),
            endAt: Carbon::parse('2026-06-20 02:00:00', 'Europe/London'),
            now: $now,
            timezone: 'Europe/London',
        );

        $this->assertSame([
            '2026-06-19' => ['2026-06-19T22:00', '2026-06-19T23:00'],
            '2026-06-20' => ['2026-06-20T00:00', '2026-06-20T01:00'],
        ], $hours);
    }

    public function test_summary_formats_range_single_temp_rain_chance_and_day_label(): void
    {
        $withRain = new DailyForecast(
            date: '2026-06-13',
            condition: WeatherCondition::PartlySunny,
            minTempC: 3,
            maxTempC: 15,
            rainChance: 20,
        );

        $this->assertSame('Partly sunny · 3–15 °C · 20% rain', $withRain->summary());
        $this->assertSame('Sat 13 Jun: Partly sunny · 3–15 °C · 20% rain', $withRain->summary(includeDayLabel: true));

        $singleTemp = new DailyForecast(
            date: '2026-06-13',
            condition: WeatherCondition::ClearSky,
            minTempC: 12,
            maxTempC: 12,
            rainChance: null,
        );

        $this->assertSame('Clear sky · 12 °C', $singleTemp->summary());
    }
}
