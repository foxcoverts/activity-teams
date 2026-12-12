<?php

namespace App\Support;

use App\Jobs\SendTaskNotification;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskHeldNotification;
use App\Notifications\TaskInvitationNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TaskNotificationWindow
{
    public const UPDATED = 'updated';

    public const CANCELLED = 'cancelled';

    public const INVITE = 'invite';

    /**
     * @param  list<string>  $changes
     */
    public static function push(Task $task, string $kind, ?string $assigneeUserId = null, array $changes = []): void
    {
        $skipAssigneeInbox = $kind !== self::INVITE
            && filled($assigneeUserId)
            && auth()->id() !== null
            && (string) auth()->id() === (string) $assigneeUserId;

        $token = Cache::lock(self::lockKey($task), 10)->block(5, function () use ($task, $kind, $assigneeUserId, $changes, $skipAssigneeInbox): string {
            $pending = Cache::get(self::cacheKey($task), [
                'token' => null,
                'kinds' => [],
                'assignee_user_id' => null,
                'changes' => [],
                'skip_assignee_inbox' => false,
            ]);

            $pending['token'] = (string) Str::uuid();
            $pending['kinds'][] = $kind;
            $pending['changes'] = array_values(array_unique(array_merge(
                $pending['changes'] ?? [],
                array_values(array_diff($changes, ['updated_at', 'sequence', 'started_at', 'completed_at'])),
            )));

            if ($assigneeUserId !== null) {
                $pending['assignee_user_id'] = $assigneeUserId;
            }

            if ($skipAssigneeInbox) {
                $pending['skip_assignee_inbox'] = true;
            }

            Cache::put(self::cacheKey($task), $pending, now()->addMinutes(10));

            return $pending['token'];
        });

        self::recordInbox($task, $kind, $assigneeUserId);

        SendTaskNotification::dispatch($task, $token)
            ->delay(now()->addMinute());
    }

    public static function recordInbox(Task $task, string $kind, ?string $assigneeUserId = null): void
    {
        $task->loadMissing(['venue', 'team', 'attendance.user']);

        $assignee = filled($assigneeUserId)
            ? User::query()->find($assigneeUserId)
            : $task->assignee();

        if (! $assignee instanceof User || $assignee->isSuspended()) {
            return;
        }

        // Calendar channel force-sends ICS without a held/invite inbox row (US-76 / US-79).
        if ($task->assigneeHasCalendarChannel()) {
            return;
        }

        if ($kind === self::INVITE) {
            $assignee->notify(new TaskInvitationNotification($task));

            return;
        }

        // Assignee acting on their own task (complete, reopen, etc.) — no self inbox noise.
        if (auth()->user()?->is($assignee)) {
            return;
        }

        $body = match ($kind) {
            self::CANCELLED => __('Cancellation of :summary is in your inbox.', [
                'summary' => $task->summary,
            ]),
            default => __('An update to :summary is in your inbox.', [
                'summary' => $task->summary,
            ]),
        };

        $assignee->notify(new TaskHeldNotification($task, $body));
    }

    /**
     * @return array{token: string, kinds: array<int, string>, assignee_user_id: ?string, changes: array<int, string>, skip_assignee_inbox?: bool}|null
     */
    public static function claim(Task $task, string $token): ?array
    {
        return Cache::lock(self::lockKey($task), 10)->block(5, function () use ($task, $token): ?array {
            $pending = Cache::get(self::cacheKey($task));

            if (! is_array($pending) || ($pending['token'] ?? null) !== $token) {
                return null;
            }

            Cache::forget(self::cacheKey($task));

            return $pending;
        });
    }

    public static function cacheKey(Task $task): string
    {
        return 'task-notification:'.$task->getKey();
    }

    public static function lockKey(Task $task): string
    {
        return 'task-notification-lock:'.$task->getKey();
    }
}
