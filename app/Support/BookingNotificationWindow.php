<?php

namespace App\Support;

use App\Jobs\SendBookingNotification;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingHeldNotification;
use App\Notifications\BookingInvitationNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BookingNotificationWindow
{
    public const UPDATED = 'updated';

    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    public const INVITE = 'invite';

    /**
     * @param  list<string>  $changes
     * @param  array{start_at: mixed, end_at: mixed, timezone: mixed}|null  $previousSchedule
     * @param  list<string>|null  $recipientUserIds
     */
    public static function push(
        Booking $booking,
        string $kind,
        ?string $cancelReason = null,
        ?string $inviteUserId = null,
        array $changes = [],
        ?array $previousSchedule = null,
        ?array $recipientUserIds = null,
        ?User $actor = null,
    ): void {
        $actorUserId = $actor instanceof User ? (string) $actor->getKey() : null;

        $token = Cache::lock(self::lockKey($booking), 10)->block(5, function () use ($booking, $kind, $cancelReason, $inviteUserId, $changes, $previousSchedule, $recipientUserIds, $actorUserId): string {
            $pending = Cache::get(self::cacheKey($booking), [
                'token' => null,
                'kinds' => [],
                'cancel_reason' => null,
                'invite_user_ids' => [],
                'changes' => [],
                'previous_schedule' => null,
                'actor_user_id' => null,
            ]);

            $pending['token'] = (string) Str::uuid();
            $pending['kinds'][] = $kind;
            $pending['changes'] = array_values(array_unique(array_merge(
                $pending['changes'] ?? [],
                array_values(array_diff($changes, ['updated_at', 'sequence'])),
            )));

            if (is_array($previousSchedule)) {
                $pending['previous_schedule'] = array_merge(
                    $previousSchedule,
                    $pending['previous_schedule'] ?? [],
                );
            }

            if ($cancelReason !== null) {
                $pending['cancel_reason'] = $cancelReason;
            }

            if ($inviteUserId !== null) {
                $pending['invite_user_ids'][] = $inviteUserId;
            }

            if (is_array($recipientUserIds)) {
                $pending['recipient_user_ids'] = array_values(array_unique($recipientUserIds));
            }

            if ($actorUserId !== null) {
                $pending['actor_user_id'] = $actorUserId;
            }

            Cache::put(self::cacheKey($booking), $pending, now()->addMinutes(10));

            return $pending['token'];
        });

        self::recordInbox($booking, $kind, $inviteUserId, $recipientUserIds, $actor);

        dispatch(new SendBookingNotification($booking, $token))
            ->delay(now()->addMinute());
    }

    /**
     * Write or collapse inbox rows immediately; the delayed job only mails and stamps digest.
     *
     * @param  list<string>|null  $recipientUserIds
     */
    public static function recordInbox(
        Booking $booking,
        string $kind,
        ?string $inviteUserId = null,
        ?array $recipientUserIds = null,
        ?User $actor = null,
    ): void {
        $booking->loadMissing(['attendees', 'activity', 'team', 'venue']);

        if ($kind === self::INVITE) {
            if ($inviteUserId === null) {
                return;
            }

            $attendee = $booking->attendees->find($inviteUserId) ?? User::query()->find($inviteUserId);

            if (! $attendee instanceof User || $attendee->isSuspended()) {
                return;
            }

            // Calendar channel force-sends ICS without a held/invite inbox row (US-76).
            if ($booking->attendeeHasCalendarChannel($attendee)) {
                return;
            }

            $attendee->notify(new BookingInvitationNotification($booking));

            return;
        }

        $attendees = $booking->attendees;

        if (is_array($recipientUserIds)) {
            $attendees = $attendees->filter(
                fn (User $attendee): bool => in_array((string) $attendee->getKey(), $recipientUserIds, true),
            );
        }

        $body = match ($kind) {
            self::CANCELLED => __('Cancellation of :activity is in your inbox.', [
                'activity' => $booking->activityTitle(),
            ]),
            self::CONFIRMED => __('Confirmation of :activity is in your inbox.', [
                'activity' => $booking->activityTitle(),
            ]),
            default => __('An update to :activity is in your inbox.', [
                'activity' => $booking->activityTitle(),
            ]),
        };

        foreach ($attendees as $attendee) {
            if ($attendee->isSuspended() || ($actor instanceof User && $attendee->is($actor))) {
                continue;
            }

            if ($booking->attendeeHasCalendarChannel($attendee)) {
                continue;
            }

            $attendee->notify(new BookingHeldNotification($booking, $body));
        }
    }

    /**
     * @return array{token: string, kinds: array<int, string>, cancel_reason: ?string, invite_user_ids: array<int, string>, changes: array<int, string>, previous_schedule: array{start_at: mixed, end_at: mixed, timezone: mixed}|null, recipient_user_ids?: array<int, string>, actor_user_id?: ?string}|null
     */
    public static function claim(Booking $booking, string $token): ?array
    {
        return Cache::lock(self::lockKey($booking), 10)->block(5, function () use ($booking, $token): ?array {
            $pending = Cache::get(self::cacheKey($booking));

            if (! is_array($pending) || ($pending['token'] ?? null) !== $token) {
                return null;
            }

            Cache::forget(self::cacheKey($booking));

            return $pending;
        });
    }

    public static function cacheKey(Booking $booking): string
    {
        return 'booking-notification:'.$booking->getKey();
    }

    public static function lockKey(Booking $booking): string
    {
        return 'booking-notification-lock:'.$booking->getKey();
    }
}
