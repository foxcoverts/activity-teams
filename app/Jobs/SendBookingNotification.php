<?php

namespace App\Jobs;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MailChannel;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingChangedMail;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingInviteMail;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingHeldNotification;
use App\Notifications\BookingInvitationNotification;
use App\Support\BookingNotificationWindow;
use App\Support\MailPreference;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class SendBookingNotification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Booking $booking,
        public string $token,
    ) {}

    public function handle(): void
    {
        $pending = BookingNotificationWindow::claim($this->booking, $this->token);

        if ($pending === null) {
            return;
        }

        $booking = $this->booking->fresh(['activity', 'venue', 'attendees']);

        if (! $booking) {
            return;
        }

        $actorUserId = filled($pending['actor_user_id'] ?? null)
            ? (string) $pending['actor_user_id']
            : null;

        if ($booking->isCancelled()) {
            $this->sendStatus($booking, fn (User $attendee): BookingCancelledMail => new BookingCancelledMail(
                $booking,
                $attendee,
                $pending['cancel_reason'] ?? null,
            ), skipDeclined: true, actorUserId: $actorUserId);

            return;
        }

        $kinds = $pending['kinds'] ?? [];
        $inviteUserIds = array_values(array_unique(array_map(
            fn (mixed $userId): string => (string) $userId,
            $pending['invite_user_ids'] ?? [],
        )));

        // First-time invitees in this window always get a plain invitation, even when
        // the booking was edited or confirmed in the same debounce window.
        if (in_array(BookingNotificationWindow::CONFIRMED, $kinds, true) && $booking->isConfirmed()) {
            $this->sendStatus($booking, fn (User $attendee): BookingConfirmedMail => new BookingConfirmedMail(
                $booking,
                $attendee,
                $pending['changes'] ?? [],
                $pending['previous_schedule'] ?? null,
            ), onlyUserIds: $this->statusRecipientUserIds(
                $booking,
                $pending['recipient_user_ids'] ?? null,
                $inviteUserIds,
            ), actorUserId: $actorUserId);
        } elseif (in_array(BookingNotificationWindow::UPDATED, $kinds, true)) {
            $this->sendStatus($booking, fn (User $attendee): BookingChangedMail => new BookingChangedMail(
                $booking,
                $attendee,
                $pending['changes'] ?? [],
                $pending['previous_schedule'] ?? null,
            ), skipOrdinaryDeclined: true, onlyUserIds: $this->statusRecipientUserIds(
                $booking,
                $pending['recipient_user_ids'] ?? null,
                $inviteUserIds,
            ), actorUserId: $actorUserId);
        }

        $this->sendInvites($booking, $inviteUserIds);
    }

    /**
     * @param  list<string>|null  $recipientUserIds
     * @param  list<string>  $inviteUserIds
     * @return list<string>|null
     */
    private function statusRecipientUserIds(Booking $booking, ?array $recipientUserIds, array $inviteUserIds): ?array
    {
        if ($inviteUserIds === []) {
            return $recipientUserIds;
        }

        $candidates = $recipientUserIds ?? $booking->attendees
            ->map(fn (User $attendee): string => (string) $attendee->getKey())
            ->all();

        return array_values(array_filter(
            $candidates,
            fn (string $userId): bool => ! in_array($userId, $inviteUserIds, true),
        ));
    }

    /**
     * @param  callable(User): BookingChangedMail|BookingConfirmedMail|BookingCancelledMail  $message
     * @param  list<string>|null  $onlyUserIds
     */
    private function sendStatus(
        Booking $booking,
        callable|Mailable $message,
        bool $skipDeclined = false,
        bool $skipOrdinaryDeclined = false,
        ?array $onlyUserIds = null,
        ?string $actorUserId = null,
    ): void {
        foreach ($booking->attendees as $attendee) {
            if ($onlyUserIds !== null && ! in_array((string) $attendee->getKey(), $onlyUserIds, true)) {
                continue;
            }

            if ($attendee->attendance?->isDeclined()) {
                if ($skipDeclined && ! $this->declinedViaImip($booking, $attendee)) {
                    continue;
                }

                if ($skipOrdinaryDeclined && ! $this->declinedReceivesUpdate($booking, $attendee)) {
                    continue;
                }
            }

            if ($attendee->isSuspended() || ! $attendee->hasVerifiedEmail()) {
                continue;
            }

            $isActor = $actorUserId !== null && (string) $attendee->getKey() === $actorUserId;
            $channelActive = $booking->attendeeHasCalendarChannel($attendee);

            // Actor: no self inbox. Still send ICS when a calendar channel is
            // open (US-76); otherwise skip update/confirm/cancel mail too.
            if ($isActor && ! $channelActive) {
                continue;
            }

            // Channel force-send: ICS mail without a held inbox row (US-76).
            $writeHeldInbox = ! $isActor && ! $channelActive;

            if ($writeHeldInbox) {
                $attendee->notify(new BookingHeldNotification(
                    $booking,
                    __('An update to :activity is in your inbox.', [
                        'activity' => $booking->activityTitle(),
                    ]),
                ));
            }

            if (! $channelActive && ! MailPreference::allows($attendee, MailChannel::BookingsUpdates, $booking)) {
                continue;
            }

            Mail::to($attendee)->send($message($attendee));

            if ($writeHeldInbox) {
                $this->markDigestNotified($attendee, BookingHeldNotification::class, $booking);
            }

            if ($booking->isCancelled()) {
                $booking->clearCalendarChannel($attendee);
            }
        }
    }

    /**
     * @param  array<int, string>  $userIds
     */
    private function sendInvites(Booking $booking, array $userIds): void
    {
        if (! $booking->acceptsInvites()) {
            return;
        }

        foreach (array_unique($userIds) as $userId) {
            $attendee = $booking->attendees->find($userId);

            if (! $attendee || $attendee->isSuspended() || ! $attendee->hasVerifiedEmail()) {
                continue;
            }

            $channelActive = $booking->attendeeHasCalendarChannel($attendee);

            // Channel force-send: ICS invite without an invitation inbox row (US-76).
            if (! $channelActive) {
                $attendee->notify(new BookingInvitationNotification($booking));
            }

            if (! $channelActive && ! MailPreference::allows($attendee, MailChannel::BookingsMail, $booking)) {
                continue;
            }

            Mail::to($attendee)->send(new BookingInviteMail($booking, $attendee));

            if (! $channelActive) {
                $this->markDigestNotified($attendee, BookingInvitationNotification::class, $booking);
            }
        }
    }

    /**
     * @param  class-string  $type
     */
    private function markDigestNotified(User $user, string $type, Booking $booking): void
    {
        $user->notifications()
            ->whereNull('read_at')
            ->where('type', $type)
            ->where('data->subject_type', $booking::class)
            ->where('data->subject_id', $booking->getKey())
            ->latest()
            ->first()
            ?->markDigestNotified();
    }

    private function declinedViaImip(Booking $booking, User $attendee): bool
    {
        $activity = $booking->activitiesAsSubject()
            ->where('event', 'attendance_updated')
            ->where('properties->attendee_id', $attendee->getKey())
            ->where('properties->status', BookingAttendeeStatus::Declined->value)
            ->latest()
            ->first();

        return $activity?->getProperty('via') === 'imip';
    }

    private function declinedReceivesUpdate(Booking $booking, User $attendee): bool
    {
        if ($booking->attendeeHasCalendarChannel($attendee)) {
            return true;
        }

        return $attendee->attendance?->isEligibleForReinvite($booking) ?? false;
    }
}
