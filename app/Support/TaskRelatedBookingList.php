<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Viewable bookings attached to a task. Upcoming (today or later, not cancelled)
 * is the default list; past rows stay available behind Show past.
 */
final class TaskRelatedBookingList
{
    /**
     * @return Collection<int, Booking>
     */
    public static function visibleFor(Task $task, User $viewer): Collection
    {
        return $task->bookings()
            ->with(['activity', 'audience', 'team'])
            ->get()
            ->filter(fn (Booking $booking): bool => $viewer->can('view', $booking))
            ->sortBy(fn (Booking $booking): array => [
                $booking->start_at?->isPast() ? 1 : 0,
                $booking->start_at->timestamp ?? PHP_INT_MAX,
            ])
            ->values();
    }

    public static function upcoming(Booking $booking): bool
    {
        if ($booking->status === BookingStatus::Cancelled) {
            return false;
        }

        return $booking->end_at !== null && $booking->end_at->greaterThanOrEqualTo(today());
    }
}
