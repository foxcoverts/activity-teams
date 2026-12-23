<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TaskAttendeeStatus;
use App\Enums\TeamFeature;
use App\Models\InboxNotification;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TaskOverdueNotification;
use Illuminate\Support\Collection;

final class OverdueTaskNudge
{
    /**
     * Record one overdue notice for the assignee and each active team manager of
     * every task that has gone overdue since the last run.
     */
    public function record(): void
    {
        Task::query()
            ->with(['team', 'attendance.user'])
            ->open()
            ->whereNull('completed_at')
            ->whereNull('overdue_notified_at')
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now())
            ->whereIn('team_id', Team::whereFeatureIsEnabled(TeamFeature::Tasks)->select('id'))
            ->eachById(function (Task $task): void {
                if (! $task->needsOverdueNotice()) {
                    return;
                }

                $notification = new TaskOverdueNotification($task);

                $this->recipients($task)->each(fn (User $user) => $user->notify($notification));

                $task->forceFill(['overdue_notified_at' => now()])->saveQuietly();
            });
    }

    /**
     * Mark every recipient's overdue notice for the task read, so a finished task
     * leaves the inbox and the digest queue.
     */
    public static function clear(Task $task): void
    {
        InboxNotification::query()
            ->where('type', TaskOverdueNotification::class)
            ->where('data->subject_type', $task::class)
            ->where('data->subject_id', $task->getKey())
            ->whereNull('read_at')
            ->get()
            ->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(Task $task): Collection
    {
        $recipients = collect();
        $attendance = $task->attendance;

        if ($attendance instanceof TaskAttendance && $attendance->status !== TaskAttendeeStatus::Declined && $attendance->user instanceof User) {
            $recipients->push($attendance->user);
        }

        if ($task->team !== null) {
            $recipients = $recipients->merge($task->team->activeManagers()->get());
        }

        return $recipients
            ->filter(fn (User $user): bool => ! $user->isSuspended() && $user->hasVerifiedEmail())
            ->unique(fn (User $user): string => (string) $user->getKey())
            ->values();
    }
}
