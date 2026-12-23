<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\BookingAttendeeStatus;
use App\Support\BookingCalendarEligibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingCalendarEligibilityTest extends TestCase
{
    /**
     * @return \Iterator<string, array{BookingAttendeeStatus|null, bool}>
     */
    public static function statuses(): \Iterator
    {
        yield 'awaiting a response' => [BookingAttendeeStatus::NeedsAction, true];
        yield 'can help' => [BookingAttendeeStatus::Accepted, true];
        yield 'maybe' => [BookingAttendeeStatus::Tentative, true];
        yield 'declined' => [BookingAttendeeStatus::Declined, false];
        yield 'not invited' => [null, false];
    }

    #[DataProvider('statuses')]
    public function test_invited_people_who_have_not_declined_can_use_the_calendar(?BookingAttendeeStatus $status, bool $allowed): void
    {
        $this->assertSame($allowed, BookingCalendarEligibility::statusAllows($status));
    }
}
