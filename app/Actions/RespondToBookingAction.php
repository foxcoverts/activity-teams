<?php

namespace App\Actions;

use App\Enums\BookingAttendeeStatus;
use App\Models\Booking;
use App\Models\User;
use App\Support\DeclinedSessions;
use App\Support\ResolveBookingInvitationInbox;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RespondToBookingAction
{
    public function __construct(
        public Booking $booking,
        public ?User $user = null
    ) {
        if ($booking->isPast()) {
            throw new InvalidArgumentException('You cannot change attendance on past bookings.');
        }
        if ($booking->isCancelled()) {
            throw new InvalidArgumentException('You cannot change attendance on cancelled bookings.');
        }
    }

    public function __invoke(
        User|string $attendee,
        BookingAttendeeStatus|string $status,
        ?string $comment = null,
        ?string $via = null,
    ): void {
        $attendeeId = is_string($attendee) ? $attendee : $attendee->id;
        $status = is_string($status) ? BookingAttendeeStatus::from($status) : $status;

        if ($status === BookingAttendeeStatus::NeedsAction) {
            throw new InvalidArgumentException('You cannot return to awaiting response.');
        }

        $author = $this->user ?? (is_string($attendee) ? User::query()->findOrFail($attendee) : $attendee);

        $attendance = $this->booking->attendees()->find($attendeeId)?->attendance;

        if ($attendance === null) {
            throw new InvalidArgumentException(__('You are not on this booking.'));
        }

        if (($attendance->status?->isSame($status) ?? false) && ($attendance->comment === $comment)) {
            return;
        }

        DB::transaction(function () use ($attendeeId, $status, $comment, $attendance, $author, $via): void {
            $clearLead = $this->booking->lead_instructor_id === $attendeeId
                && $status !== BookingAttendeeStatus::Accepted;

            $pivot = [
                'status' => $status->value,
                'comment' => $comment ?? $attendance->comment,
            ];

            if ($status === BookingAttendeeStatus::Declined) {
                $pivot['declined_sessions'] = DeclinedSessions::from($attendance->declined_sessions)
                    ->withBooking($this->booking)
                    ->toArray();
            }

            $this->booking->attendees()->syncWithoutDetaching([
                $attendeeId => $pivot,
            ]);

            $properties = [
                'attendee_id' => $attendeeId,
                'status' => $status->value,
                'comment' => $comment,
            ];

            if (filled($via)) {
                $properties['via'] = $via;
            }

            if ($clearLead) {
                activity()->withoutLogging(
                    fn (): bool => (new ClearLeadInstructorAction)($this->booking, $author),
                );

                $this->booking->refresh();
                $properties['booking_status'] = $this->booking->status->value;

                activity()
                    ->causedBy($author)
                    ->performedOn($this->booking)
                    ->withProperties($properties)
                    ->event('lead_stepped_down')
                    ->log('lead_stepped_down');

                return;
            }

            activity()
                ->causedBy($author)
                ->performedOn($this->booking)
                ->withProperties($properties)
                ->event('attendance_updated')
                ->log('Attendance updated');
        });

        $responder = User::query()->find($attendeeId);

        if ($responder instanceof User) {
            resolve(ResolveBookingInvitationInbox::class)($this->booking, $responder);
        }
    }
}
