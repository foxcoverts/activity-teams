<?php

namespace App\Support\Mobile;

use App\Enums\BookingAttendeeStatus;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rota-style upcoming bookings for the `/m` Bookings tab (Member rota semantics).
 */
final class MemberBookingAgenda
{
    public function __construct(public User $user) {}

    /**
     * @return Collection<int, Booking>
     */
    public function rota(): Collection
    {
        return Booking::query()
            ->with([
                'activity',
                'audience',
                'team',
                'venue',
                'attendees' => fn ($query) => $query->where('users.id', $this->user->getKey()),
            ])
            ->todayOrFuture()
            ->notCancelled()
            ->attendeeStatus($this->user, [
                BookingAttendeeStatus::Accepted,
                BookingAttendeeStatus::Tentative,
            ])
            ->orderBy('start_at')
            ->orderBy('end_at')
            ->get();
    }
}
