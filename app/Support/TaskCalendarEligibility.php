<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TaskAttendeeStatus;
use App\Models\Task;
use App\Models\User;

/**
 * Who may add a task to their calendar or have the invite emailed: the current assignee
 * while their PARTSTAT is still an active assignment.
 */
final class TaskCalendarEligibility
{
    public static function allows(Task $task, User $viewer): bool
    {
        $task->loadMissing('attendance');

        if (! $task->isAssignedTo($viewer)) {
            return false;
        }

        return self::statusAllows($task->attendance?->status);
    }

    public static function statusAllows(TaskAttendeeStatus|string|null $status): bool
    {
        $value = $status instanceof TaskAttendeeStatus ? $status->value : $status;

        return in_array($value, [
            TaskAttendeeStatus::NeedsAction->value,
            TaskAttendeeStatus::Accepted->value,
            TaskAttendeeStatus::Tentative->value,
            TaskAttendeeStatus::InProcess->value,
        ], true);
    }
}
