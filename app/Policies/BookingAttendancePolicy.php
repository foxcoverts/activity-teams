<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Support\BookingDayWindow;
use Carbon\CarbonImmutable;

class BookingAttendancePolicy
{
    public function viewAny(User $user, Booking $booking): bool
    {
        return $user->can('view', $booking);
    }

    public function create(User $user, Booking $booking): bool
    {
        return $this->managesBooking($user, $booking);
    }

    public function view(User $user, BookingAttendance $attendance): bool
    {
        return $user->can('update', $attendance) || $user->can('view', $attendance->booking);
    }

    public function update(User $user, BookingAttendance $attendance): bool
    {
        $booking = $attendance->booking;
        if ($booking->isPast() || $booking->isCancelled()) {
            return false;
        }
        if ($attendance->user?->isSuspended()) {
            return false;
        }
        if ($this->managesBooking($user, $booking)) {
            return true;
        }

        return $attendance->user?->is($user) && $attendance->exists;
    }

    public function override(User $user, BookingAttendance $attendance): bool
    {
        $booking = $attendance->pivotParent instanceof Booking
            ? $attendance->pivotParent
            : $attendance->booking;

        if ($booking->isCancelled()) {
            return false;
        }

        $attendance->loadMissing('user');

        if ($attendance->user?->isSuspended()) {
            return false;
        }

        return $this->managesBooking($user, $booking);
    }

    public function delete(User $user, BookingAttendance $attendance): bool
    {
        if ($attendance->isLeadInstructor() && $attendance->isAccepted()) {
            return false;
        }

        $booking = $attendance->pivotParent instanceof Booking
            ? $attendance->pivotParent
            : $attendance->booking;

        return $this->managesBooking($user, $booking);
    }

    /**
     * Phone numbers: attendees and the lead can reach each other, and attendees can reach an
     * attending team manager, until the booking's last day ends. There is no earlier start.
     * Team managers may view any attendee's phone without a time window (same data as Members).
     */
    public function viewPhone(User $viewer, BookingAttendance $attendance): bool
    {
        [$booking, $subject] = $this->contactParties($attendance);

        if ($this->managesBooking($viewer, $booking)) {
            return $this->managerMayViewContact($viewer, $subject, $booking);
        }

        if (! $this->canContact($viewer, $subject, $booking) || now()->greaterThan($this->windowEnd($booking))) {
            return false;
        }

        return $booking->isLead($viewer)
            || $booking->isLead($subject)
            || ($booking->team !== null && $subject->manages($booking->team));
    }

    /**
     * Emergency contacts: attendees and the lead, only on the booking's own dates.
     * Team managers may view any attendee's emergency contact without a time window.
     */
    public function viewEmergencyContact(User $viewer, BookingAttendance $attendance): bool
    {
        [$booking, $subject] = $this->contactParties($attendance);

        if ($this->managesBooking($viewer, $booking)) {
            return $this->managerMayViewContact($viewer, $subject, $booking);
        }

        if (! $this->canContact($viewer, $subject, $booking)) {
            return false;
        }

        $now = now();

        if ($now->lessThan($this->windowStart($booking)) || $now->greaterThan($this->windowEnd($booking))) {
            return false;
        }

        return $booking->isLead($viewer) || $booking->isLead($subject);
    }

    /**
     * Offline storage of a phone number on the viewer's device: the same people as viewPhone,
     * only while the booking is in the today-and-tomorrow horizon. Display stays bounded by
     * the viewPhone window on the device.
     */
    public function warmPhone(User $viewer, BookingAttendance $attendance): bool
    {
        [$booking] = $this->contactParties($attendance);

        return $this->inWarmHorizon($booking) && $this->viewPhone($viewer, $attendance);
    }

    /**
     * Offline storage of an emergency contact: the lead and an attendee in either direction,
     * or a team manager, from the day before the booking starts. This relaxes when the data
     * may be downloaded, not when it may be shown: the device still withholds it until the
     * viewEmergencyContact window opens. It never covers an attending non-lead manager.
     */
    public function warmEmergencyContact(User $viewer, BookingAttendance $attendance): bool
    {
        [$booking, $subject] = $this->contactParties($attendance);

        if (! $this->inWarmHorizon($booking)) {
            return false;
        }

        if ($this->managesBooking($viewer, $booking)) {
            return $this->managerMayViewContact($viewer, $subject, $booking);
        }

        if (! $this->canContact($viewer, $subject, $booking)) {
            return false;
        }

        return $booking->isLead($viewer) || $booking->isLead($subject);
    }

    private function inWarmHorizon(Booking $booking): bool
    {
        return ! $booking->isCancelled()
            && BookingDayWindow::forBooking($booking)?->inWarmHorizon(now()) === true;
    }

    private function managerMayViewContact(User $viewer, ?User $subject, Booking $booking): bool
    {
        return $subject instanceof User
            && ! $viewer->is($subject)
            && ! $booking->isCancelled()
            && ! $viewer->isSuspended()
            && ! $subject->isSuspended();
    }

    /**
     * @return array{0: Booking, 1: User}
     */
    private function contactParties(BookingAttendance $attendance): array
    {
        // An eager-loaded pivot only has an empty Booking as its parent.
        $booking = $attendance->pivotParent instanceof Booking && $attendance->pivotParent->exists
            ? $attendance->pivotParent
            : $attendance->booking;
        $booking->loadMissing('team');

        $attendance->loadMissing('user');

        return [$booking, $attendance->user];
    }

    private function canContact(User $viewer, ?User $subject, Booking $booking): bool
    {
        if (
            ! $subject instanceof User
            || $viewer->is($subject)
            || $booking->isCancelled()
            || $booking->start_at === null
            || $booking->end_at === null
            || $viewer->isSuspended()
            || $subject->isSuspended()
        ) {
            return false;
        }

        return $this->isAttending($booking, $viewer) && $this->isAttending($booking, $subject);
    }

    private function isAttending(Booking $booking, User $user): bool
    {
        $booking->loadMissing('attendees');

        $attendance = $booking->attendees->find($user->getKey())?->attendance;

        return $attendance !== null
            && ($attendance->isAccepted() || $attendance->isTentative());
    }

    private function windowStart(Booking $booking): CarbonImmutable
    {
        return $booking->start_at->toImmutable()->setTimezone($booking->timezone)->startOfDay();
    }

    private function windowEnd(Booking $booking): CarbonImmutable
    {
        return $booking->end_at->toImmutable()->setTimezone($booking->timezone)->endOfDay();
    }

    private function managesBooking(User $user, Booking $booking): bool
    {
        $booking->loadMissing('team');

        return $booking->team !== null && $user->manages($booking->team);
    }
}
