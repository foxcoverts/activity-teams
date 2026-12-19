<?php

namespace App\Support\Mobile;

use App\Enums\BookingAttendeeStatus;
use App\Models\Booking;
use App\Models\User;
use App\Support\BookingDayWindow;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rota-style upcoming bookings for the `/m` Bookings tab (Member rota semantics).
 */
final class MemberBookingAgenda
{
    public function __construct(public User $user) {}

    /**
     * Accepted or tentative, non-cancelled bookings whose last day has not ended in the
     * booking's own timezone. The query reaches two days back so a booking still current
     * in a timezone behind the application clock is not dropped before that check.
     *
     * @return Collection<int, Booking>
     */
    public function rota(): Collection
    {
        $now = now();

        return Booking::query()
            ->with([
                'activity',
                'audience',
                'team',
                'venue',
                'attendees' => fn ($query) => $query->where('users.id', $this->user->getKey()),
            ])
            ->where('end_at', '>=', $now->copy()->subDays(2))
            ->notCancelled()
            ->attendeeStatus($this->user, [
                BookingAttendeeStatus::Accepted,
                BookingAttendeeStatus::Tentative,
            ])
            ->orderBy('start_at')
            ->orderBy('end_at')
            ->get()
            ->filter(fn (Booking $booking): bool => BookingDayWindow::forBooking($booking)?->lastDayEnd->greaterThan($now) === true)
            ->values();
    }
}
