<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;

/**
 * Picks a led booking rich enough for the Lead instructor tour (another attendee
 * on the guest list) that is also visible on the dashboard.
 */
final class LeadTourBookings
{
    public const string SOURCE_THIS_WEEK = 'this-week';

    public const string SOURCE_NEXT_LED = 'next-led';

    public function __construct(public User $user, public ?Team $team = null) {}

    public function preferred(): ?Booking
    {
        return $this->preferredWithSource()['booking'];
    }

    /**
     * @return array{booking: ?Booking, source: ?string}
     */
    public function preferredWithSource(): array
    {
        $dashboard = new MemberDashboard($this->user, $this->team);

        foreach ($dashboard->thisWeek()['rows'] as $booking) {
            if ($this->isSuitable($booking)) {
                return ['booking' => $booking, 'source' => self::SOURCE_THIS_WEEK];
            }
        }

        foreach ($dashboard->nextLedDay() as $booking) {
            if ($this->isSuitable($booking)) {
                return ['booking' => $booking, 'source' => self::SOURCE_NEXT_LED];
            }
        }

        return ['booking' => null, 'source' => null];
    }

    public function isAvailableOnDashboard(): bool
    {
        return $this->preferred() instanceof Booking;
    }

    public function isSuitable(Booking $booking): bool
    {
        if (
            $booking->isCancelled()
            || ! $booking->isLead($this->user)
            || $booking->end_at === null
            || $booking->end_at->lt(now())
        ) {
            return false;
        }

        if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Tentative], true)) {
            return false;
        }

        return $this->hasOtherAttendee($booking);
    }

    private function hasOtherAttendee(Booking $booking): bool
    {
        return $booking->attendees()
            ->where('users.id', '!=', $this->user->getKey())
            ->exists();
    }
}
