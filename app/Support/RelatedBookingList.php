<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Viewable related bookings for a booking, in the same order as the Filament panel.
 */
final class RelatedBookingList
{
    /**
     * @return Collection<int, Booking>
     */
    public static function visibleFor(Booking $booking, User $viewer): Collection
    {
        $booking->loadMissing('related.activity', 'related.audience');

        return $booking->related
            ->filter(fn (Booking $related): bool => $viewer->can('view', $related))
            ->values();
    }
}
