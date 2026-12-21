<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\BookingDayWindow;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookingDayWindowTest extends TestCase
{
    public function test_bounds_are_local_midnights_in_the_booking_timezone(): void
    {
        $window = BookingDayWindow::between(
            CarbonImmutable::parse('2026-11-10 14:00', 'Europe/London'),
            CarbonImmutable::parse('2026-11-10 18:00', 'Europe/London'),
            'Europe/London',
        );

        $this->assertSame('2026-11-10T00:00:00+00:00', $window->firstDayStart->toIso8601String());
        $this->assertSame('2026-11-11T00:00:00+00:00', $window->lastDayEnd->toIso8601String());
        $this->assertSame('2026-11-09T00:00:00+00:00', $window->warmFrom()->toIso8601String());
    }

    public function test_bounds_use_calendar_days_across_a_clock_change(): void
    {
        // British Summer Time ends at 02:00 on Sunday 25 October 2026.
        $window = BookingDayWindow::between(
            CarbonImmutable::parse('2026-10-25 10:00', 'Europe/London'),
            CarbonImmutable::parse('2026-10-25 16:00', 'Europe/London'),
            'Europe/London',
        );

        $this->assertSame('2026-10-24T00:00:00+01:00', $window->warmFrom()->toIso8601String());
        $this->assertSame('2026-10-25T00:00:00+01:00', $window->firstDayStart->toIso8601String());
        $this->assertSame('2026-10-26T00:00:00+00:00', $window->lastDayEnd->toIso8601String());
    }

    public function test_bounds_follow_the_booking_timezone_not_utc(): void
    {
        $window = BookingDayWindow::between(
            CarbonImmutable::parse('2026-11-10 20:00', 'America/New_York'),
            CarbonImmutable::parse('2026-11-10 22:00', 'America/New_York'),
            'America/New_York',
        );

        $this->assertTrue($window->inWarmHorizon(CarbonImmutable::parse('2026-11-11 04:59', 'UTC')));
        $this->assertFalse($window->inWarmHorizon(CarbonImmutable::parse('2026-11-11 05:00', 'UTC')));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function horizonMoments(): array
    {
        return [
            'two days before' => ['2026-11-08 23:59:59', false],
            'midnight the day before' => ['2026-11-09 00:00:00', true],
            'the evening before' => ['2026-11-09 20:00:00', true],
            'on the first day' => ['2026-11-10 09:00:00', true],
            'during a multi-day booking' => ['2026-11-11 12:00:00', true],
            'last moment of the last day' => ['2026-11-12 23:59:59', true],
            'midnight after the last day' => ['2026-11-13 00:00:00', false],
        ];
    }

    #[DataProvider('horizonMoments')]
    public function test_warm_horizon_covers_today_and_tomorrow(string $now, bool $expected): void
    {
        $window = BookingDayWindow::between(
            CarbonImmutable::parse('2026-11-10 09:00', 'Europe/London'),
            CarbonImmutable::parse('2026-11-12 17:00', 'Europe/London'),
            'Europe/London',
        );

        $this->assertSame($expected, $window->inWarmHorizon(CarbonImmutable::parse($now, 'Europe/London')));
    }

    public function test_a_booking_ending_before_it_starts_is_never_warmable(): void
    {
        $window = BookingDayWindow::between(
            CarbonImmutable::parse('2026-11-12 09:00', 'Europe/London'),
            CarbonImmutable::parse('2026-11-10 17:00', 'Europe/London'),
            'Europe/London',
        );

        $this->assertFalse($window->isValid());
        $this->assertFalse($window->inWarmHorizon(CarbonImmutable::parse('2026-11-11 12:00', 'Europe/London')));
    }
}
