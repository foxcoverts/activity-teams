<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\BookingDuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookingDurationTest extends TestCase
{
    /**
     * @return array<string, array{int, int, int}>
     */
    public static function durations(): array
    {
        return [
            'quarter hour' => [15, 0, 15],
            'hour and a half' => [90, 1, 30],
            'two hours' => [120, 2, 0],
            'a full day' => [1440, 24, 0],
        ];
    }

    #[DataProvider('durations')]
    public function test_splits_and_recombines_whole_minutes(int $total, int $hours, int $minutes): void
    {
        $this->assertSame(['hours' => $hours, 'minutes' => $minutes], BookingDuration::split($total));
        $this->assertSame($total, BookingDuration::combine($hours, $minutes));
    }

    public function test_negative_values_count_as_zero(): void
    {
        $this->assertSame(['hours' => 0, 'minutes' => 0], BookingDuration::split(-30));
        $this->assertSame(60, BookingDuration::combine(1, -30));
    }

    public function test_bounds_are_inclusive(): void
    {
        $this->assertFalse(BookingDuration::isWithinBounds(14));
        $this->assertTrue(BookingDuration::isWithinBounds(15));
        $this->assertTrue(BookingDuration::isWithinBounds(1440));
        $this->assertFalse(BookingDuration::isWithinBounds(1441));
    }
}
