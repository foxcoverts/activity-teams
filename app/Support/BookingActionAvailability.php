<?php

namespace App\Support;

use App\Enums\BookingAttendeeResponse;
use App\Enums\TeamFeature;
use App\Models\Booking;
use App\Models\BookingDebrief;
use App\Models\LogbookEntry;
use App\Models\User;

final class BookingActionAvailability
{
    public static function confirmAttendance(Booking $booking, mixed $user): bool
    {
        if (! $user instanceof User || $booking->isCancelled() || ! $booking->isOnOrAfterSessionDay()) {
            return false;
        }

        $booking->loadMissing('team');

        return $booking->isLead($user)
            || ($booking->team !== null && $user->manages($booking->team));
    }

    public static function completeDebrief(Booking $booking, mixed $user): bool
    {
        if (! $user instanceof User || $booking->isCancelled() || ! $booking->isOnOrAfterSessionDay()) {
            return false;
        }

        $booking->loadMissing(['team', 'debrief']);

        if (
            $booking->team === null
            || ! $booking->team->featureEnabled(TeamFeature::Debrief)
            || $booking->debrief instanceof BookingDebrief
        ) {
            return false;
        }

        return $booking->isLead($user)
            || $user->manages($booking->team);
    }

    public static function respond(Booking $booking, mixed $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        $booking->loadMissing('attendees');

        if (
            ! $booking->acceptsInvites()
            || ! $user->can('respond', [$booking, $user])
        ) {
            return false;
        }

        $status = $booking->attendees->firstWhere('id', $user->getKey())?->attendance?->status;

        return BookingAttendeeResponse::availableFor($status) !== [];
    }

    public static function logbookEntry(Booking $booking, mixed $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return LogbookEntry::query()
            ->where('user_id', $user->getKey())
            ->where('booking_id', $booking->getKey())
            ->exists()
            || resolve(Logbook::class)->canAdd($user, $booking);
    }

    public static function bookingKeys(Booking $booking, mixed $user): bool
    {
        return $user instanceof User
            && BookingPeople::viewerMaySeeBookingKeys($booking, $user);
    }
}
