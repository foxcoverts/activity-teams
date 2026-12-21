<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Weather;

use App\Support\Weather\SessionHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\TestCase;

final class SessionHoursTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_hours_by_date_covers_whole_past_session(): void
    {
        $hours = SessionHours::hoursByDate(
            startAt: Date::parse('2026-06-01 10:00:00', 'Europe/London'),
            endAt: Date::parse('2026-06-01 13:00:00', 'Europe/London'),
            timezone: 'Europe/London',
        );

        $this->assertSame([
            '2026-06-01' => [
                '2026-06-01T10:00',
                '2026-06-01T11:00',
                '2026-06-01T12:00',
            ],
        ], $hours);
    }

    public function test_hours_by_date_groups_multi_day_sessions_with_immutable_dates(): void
    {
        $hours = SessionHours::hoursByDate(
            startAt: CarbonImmutable::parse('2026-06-11 22:00:00', 'Europe/London'),
            endAt: CarbonImmutable::parse('2026-06-12 02:00:00', 'Europe/London'),
            timezone: 'Europe/London',
        );

        $this->assertSame([
            '2026-06-11' => ['2026-06-11T22:00', '2026-06-11T23:00'],
            '2026-06-12' => ['2026-06-12T00:00', '2026-06-12T01:00'],
        ], $hours);
    }
}
