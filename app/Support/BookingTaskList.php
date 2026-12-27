<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Booking;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Viewable tasks attached to a booking, ordered for the Filament and `/m` lists.
 */
final class BookingTaskList
{
    /**
     * @return Collection<int, Task>
     */
    public static function visibleFor(Booking $booking, User $viewer): Collection
    {
        return $booking->tasks()
            ->with(['attendance.user', 'team'])
            ->orderedForList()
            ->get()
            ->filter(fn (Task $task): bool => $viewer->can('view', $task))
            ->values();
    }
}
