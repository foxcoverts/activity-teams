<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\InboxNotification;
use App\Models\User;
use App\Notifications\BookingHeldNotification;
use App\Notifications\BookingInvitationNotification;

final class ResolveBookingInvitationInbox
{
    public function __invoke(Booking $booking, ?User $attendee = null): void
    {
        $query = InboxNotification::query()
            ->whereNull('read_at')
            ->whereIn('type', [
                BookingInvitationNotification::class,
                BookingHeldNotification::class,
            ])
            ->where('data->subject_type', Booking::class)
            ->where('data->subject_id', $booking->getKey())
            ->orderBy('id');

        if ($attendee instanceof User) {
            $query
                ->where('notifiable_type', $attendee->getMorphClass())
                ->where('notifiable_id', $attendee->getKey());
        }

        $query->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }
}
