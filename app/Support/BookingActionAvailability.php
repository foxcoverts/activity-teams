<?php

namespace App\Support;

use App\Enums\TeamFeature;
use App\Models\Booking;
use App\Models\BookingDebrief;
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
}
