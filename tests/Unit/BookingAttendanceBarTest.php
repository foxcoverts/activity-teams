<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\BookingAttendeeStatus;
use App\Support\BookingAttendanceBar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingAttendanceBarTest extends TestCase
{
    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('statuses')]
    public function test_record_classes_match_filament_attendance_language(
        ?BookingAttendeeStatus $status,
        array $expected,
    ): void {
        $this->assertSame($expected, BookingAttendanceBar::recordClasses($status));
    }

    /**
     * @return \Iterator<string, array{BookingAttendeeStatus|null, list<string>}>
     */
    public static function statuses(): \Iterator
    {
        yield 'accepted' => [BookingAttendeeStatus::Accepted, ['booking-row--attendance-accepted']];
        yield 'tentative' => [BookingAttendeeStatus::Tentative, ['booking-row--attendance-tentative']];
        yield 'needs action' => [BookingAttendeeStatus::NeedsAction, ['booking-row--attendance-needs-action']];
        yield 'declined' => [BookingAttendeeStatus::Declined, ['booking-row--attendance-declined']];
        yield 'missing' => [null, []];
    }
}
