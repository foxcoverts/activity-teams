<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\BookingSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookingScheduleTest extends TestCase
{
    private function wednesdayNoon(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-09 12:00:00', 'Europe/London');
    }

    public function test_defaults_to_next_saturday_at_ten_for_two_hours(): void
    {
        $schedule = new BookingSchedule;

        $this->assertSame('2026-12-12 10:00', $schedule->start('Europe/London', $this->wednesdayNoon())->format('Y-m-d H:i'));
        $this->assertSame('2026-12-12 12:00', $schedule->end('Europe/London', $this->wednesdayNoon())->format('Y-m-d H:i'));
    }

    public function test_uses_the_configured_start_and_duration(): void
    {
        $schedule = new BookingSchedule('next Sunday 09:30', 90);

        $this->assertSame('2026-12-13 09:30', $schedule->start('Europe/London', $this->wednesdayNoon())->format('Y-m-d H:i'));
        $this->assertSame('2026-12-13 11:00', $schedule->end('Europe/London', $this->wednesdayNoon())->format('Y-m-d H:i'));
    }

    public function test_end_falls_on_the_next_day_when_the_duration_crosses_midnight(): void
    {
        $schedule = new BookingSchedule('next Saturday 18:00', 480);

        $end = $schedule->end('Europe/London', $this->wednesdayNoon());

        $this->assertSame('2026-12-13 02:00', $end->format('Y-m-d H:i'));
    }

    public function test_end_is_measured_in_elapsed_minutes_across_a_clock_change(): void
    {
        $now = CarbonImmutable::parse('2027-03-27 12:00:00', 'Europe/London');
        $schedule = new BookingSchedule('next Sunday 00:30', 120);

        $end = $schedule->end('Europe/London', $now);

        $this->assertSame(7200, $end->getTimestamp() - $schedule->start('Europe/London', $now)->getTimestamp());
    }

    public function test_start_uses_the_given_timezone(): void
    {
        $now = CarbonImmutable::parse('2026-12-12 02:00:00', 'UTC');
        $schedule = new BookingSchedule('next Saturday 10:00', 120);

        $this->assertSame('2026-12-12 10:00', $schedule->start('America/New_York', $now)->format('Y-m-d H:i'));
        $this->assertSame('America/New_York', $schedule->start('America/New_York', $now)->timezoneName);
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function unusableStarts(): array
    {
        return [
            'missing' => [null],
            'blank' => ['  '],
            'garbage' => ['banana'],
            'in the past' => ['yesterday 10:00'],
            'too far ahead' => ['+5 years'],
        ];
    }

    #[DataProvider('unusableStarts')]
    public function test_falls_back_to_the_default_start_when_the_expression_is_unusable(?string $expression): void
    {
        $schedule = new BookingSchedule($expression, 120);

        $this->assertSame('2026-12-12 10:00', $schedule->start('Europe/London', $this->wednesdayNoon())->format('Y-m-d H:i'));
    }

    /**
     * @return array<string, array{?int}>
     */
    public static function unusableDurations(): array
    {
        return [
            'missing' => [null],
            'zero' => [0],
            'too short' => [5],
            'too long' => [5000],
        ];
    }

    #[DataProvider('unusableDurations')]
    public function test_falls_back_to_two_hours_when_the_duration_is_unusable(?int $duration): void
    {
        $this->assertSame(BookingSchedule::DEFAULT_DURATION, (new BookingSchedule(null, $duration))->durationInMinutes());
    }

    public function test_keeps_a_duration_at_either_limit(): void
    {
        $this->assertSame(15, (new BookingSchedule(null, 15))->durationInMinutes());
        $this->assertSame(1440, (new BookingSchedule(null, 1440))->durationInMinutes());
    }
}
