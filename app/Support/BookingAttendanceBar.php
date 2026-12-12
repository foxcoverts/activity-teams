<?php

namespace App\Support;

use App\Enums\BookingAttendeeStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Models\Booking;
use App\Models\User;

/**
 * Left attendance colour bar shared by Filament booking tables/calendar and `/m` lists.
 */
final class BookingAttendanceBar
{
    /**
     * @return list<string>
     */
    public static function recordClasses(BookingAttendeeStatus|PastBookingAttendeeStatus|null $status): array
    {
        if ($status === null) {
            return [];
        }

        return match (BookingAttendeeStatus::from($status->value)) {
            BookingAttendeeStatus::Accepted => ['booking-row--attendance-accepted'],
            BookingAttendeeStatus::Tentative => ['booking-row--attendance-tentative'],
            BookingAttendeeStatus::NeedsAction => ['booking-row--attendance-needs-action'],
            BookingAttendeeStatus::Declined => ['booking-row--attendance-declined'],
        };
    }

    /**
     * @return list<string>
     */
    public static function forViewer(Booking $booking, User $viewer): array
    {
        $status = $booking->attendees
            ->firstWhere('id', $viewer->getKey())
            ?->attendance
            ?->status;

        return self::recordClasses($status);
    }
}
