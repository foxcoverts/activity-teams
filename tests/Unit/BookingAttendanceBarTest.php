<?php

namespace Tests\Unit;

use App\Enums\BookingAttendeeStatus;
use App\Support\BookingAttendanceBar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookingAttendanceBarTest extends TestCase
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
     * @return array<string, array{0: ?BookingAttendeeStatus, 1: list<string>}>
     */
    public static function statuses(): array
    {
        return [
            'accepted' => [BookingAttendeeStatus::Accepted, ['booking-row--attendance-accepted']],
            'tentative' => [BookingAttendeeStatus::Tentative, ['booking-row--attendance-tentative']],
            'needs action' => [BookingAttendeeStatus::NeedsAction, ['booking-row--attendance-needs-action']],
            'declined' => [BookingAttendeeStatus::Declined, ['booking-row--attendance-declined']],
            'missing' => [null, []],
        ];
    }
}
