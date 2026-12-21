<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\Booking;
use App\Models\User;
use App\Support\MemberDashboard;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MemberDashboardTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_window_start_is_midnight_in_the_bookings_timezone(): void
    {
        Carbon::setTestNow('2026-11-03 23:30:00');

        $booking = $this->booking('2026-11-10 14:00:00', 'Asia/Tokyo');
        $start = (new MemberDashboard(new User))->windowStart($booking);

        $this->assertSame('2026-11-04 00:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Tokyo', $start->timezoneName);
    }

    #[DataProvider('windowCases')]
    public function test_in_window(
        string $nowUtc,
        string $startAt,
        string $timezone,
        bool $expected,
    ): void {
        Carbon::setTestNow($nowUtc);

        $booking = $this->booking($startAt, $timezone);
        $dashboard = new MemberDashboard(new User);

        $this->assertSame($expected, $dashboard->inWindow($booking));
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function windowCases(): array
    {
        // now 2026-11-03 23:30 UTC: Tokyo local day is 4 Nov, London still 3 Nov.
        // Seven days from Tokyo start includes 10 Nov; from London it does not.
        return [
            'tokyo booking inside its seven-day window' => [
                '2026-11-03 23:30:00',
                '2026-11-10 14:00:00',
                'Asia/Tokyo',
                true,
            ],
            'london booking outside its seven-day window' => [
                '2026-11-03 23:30:00',
                '2026-11-10 14:00:00',
                'Europe/London',
                false,
            ],
            'booking ending at window start is still inside' => [
                '2026-11-03 12:00:00',
                '2026-11-02 22:00:00',
                'UTC',
                true,
            ],
            'booking starting at the far edge of the window is outside' => [
                '2026-11-03 12:00:00',
                '2026-11-10 00:00:00',
                'UTC',
                false,
            ],
            'booking starting just inside the far edge is inside' => [
                '2026-11-03 12:00:00',
                '2026-11-09 23:00:00',
                'UTC',
                true,
            ],
        ];
    }

    private function booking(string $startAt, string $timezone): Booking
    {
        $start = Carbon::parse($startAt, $timezone)->utc();

        return new Booking([
            'timezone' => $timezone,
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(2),
        ]);
    }
}
