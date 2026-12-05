<?php

namespace App\Support;

use App\Models\InboxNotification;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskInvitationNotification;

final class ResolveTaskInvitationInbox
{
    public function __invoke(Task $task, ?User $assignee = null): void
    {
        $query = InboxNotification::query()
            ->whereNull('read_at')
            ->where('type', TaskInvitationNotification::class)
            ->where('data->subject_type', Task::class)
            ->where('data->subject_id', $task->getKey())
            ->orderBy('id');

        if ($assignee instanceof User) {
            $query
                ->where('notifiable_type', $assignee->getMorphClass())
                ->where('notifiable_id', $assignee->getKey());
        }

        $query->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }
}
