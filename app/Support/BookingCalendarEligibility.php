<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\BookingAttendeeStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Models\Booking;
use App\Models\User;

/**
 * Who may add a booking to their calendar or have the invite emailed: someone invited to a booking that still
 * takes responses, who has not declined. Not tied to team membership, so an invited guest qualifies too.
 */
final class BookingCalendarEligibility
{
    public static function allows(Booking $booking, User $viewer): bool
    {
        if (! $booking->acceptsInvites()) {
            return false;
        }

        $attendee = $booking->relationLoaded('attendees')
            ? $booking->attendees->firstWhere('id', $viewer->getKey())
            : $booking->attendees()->whereKey($viewer->getKey())->first();

        return self::statusAllows($attendee?->attendance?->status);
    }

    public static function statusAllows(BookingAttendeeStatus|PastBookingAttendeeStatus|string|null $status): bool
    {
        return BookingAttendeeStatus::NeedsAction->isSame($status)
            || BookingAttendeeStatus::Accepted->isSame($status)
            || BookingAttendeeStatus::Tentative->isSame($status);
    }
}
