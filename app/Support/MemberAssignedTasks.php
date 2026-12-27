<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TaskAttendeeStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Open tasks assigned to a member: invites plus accepted, maybe, and in-process work.
 * The member Tasks list and the dashboard teasers share this query.
 */
final class MemberAssignedTasks
{
    /**
     * @return Builder<Task>
     */
    public static function query(User $user, Team|string|null $team = null): Builder
    {
        $teamId = $team instanceof Team ? (string) $team->getKey() : $team;

        return Task::query()
            ->visibleTo($user)
            ->when(filled($teamId), fn (Builder $query) => $query->where('team_id', $teamId))
            ->with(['team', 'venue', 'attendance'])
            ->whereHas(
                'attendance',
                fn (Builder $attendance): Builder => $attendance
                    ->where('user_id', $user->getKey())
                    ->whereIn('status', array_map(
                        fn (TaskAttendeeStatus $status): string => $status->value,
                        TaskAttendeeStatus::activeAssignments(),
                    )),
            );
    }

    public static function includes(User $user, Task $task): bool
    {
        return self::query($user)
            ->open()
            ->whereKey($task->getKey())
            ->exists();
    }

    /**
     * Open assignments whose due time has passed, including unanswered invites.
     *
     * @return Collection<int, Task>
     */
    public static function overdue(User $user, Team|string|null $team = null): Collection
    {
        return self::query($user, $team)
            ->open()
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->oldest('due_at')
            ->get();
    }

    /**
     * Unanswered invites that are not yet overdue.
     *
     * @return Collection<int, Task>
     */
    public static function invites(User $user, Team|string|null $team = null): Collection
    {
        return self::unansweredQuery($user, $team)
            ->where(function (Builder $query): void {
                $query->whereNull('due_at')
                    ->orWhere('due_at', '>=', now());
            })
            ->orderedForList()
            ->get();
    }

    /**
     * Every open unanswered invite, overdue or not.
     *
     * @return Collection<int, Task>
     */
    public static function unanswered(User $user, Team|string|null $team = null): Collection
    {
        return self::unansweredQuery($user, $team)
            ->orderedForList()
            ->get();
    }

    /**
     * Accepted, maybe, or in-process assignments that are not overdue.
     *
     * @return Collection<int, Task>
     */
    public static function assigned(User $user, Team|string|null $team = null): Collection
    {
        $accepted = array_map(
            fn (TaskAttendeeStatus $status): string => $status->value,
            array_values(array_filter(
                TaskAttendeeStatus::activeAssignments(),
                fn (TaskAttendeeStatus $status): bool => $status !== TaskAttendeeStatus::NeedsAction,
            )),
        );

        return self::query($user, $team)
            ->open()
            ->whereHas(
                'attendance',
                fn (Builder $attendance): Builder => $attendance
                    ->where('user_id', $user->getKey())
                    ->whereIn('status', $accepted),
            )
            ->where(function (Builder $query): void {
                $query->whereNull('due_at')
                    ->orWhere('due_at', '>=', now());
            })
            ->orderedForList()
            ->get();
    }

    /**
     * @return array{
     *     overdue: Collection<int, Task>,
     *     invites: Collection<int, Task>,
     *     assigned: Collection<int, Task>
     * }
     */
    public static function grouped(User $user, Team|string|null $team = null): array
    {
        return [
            'overdue' => self::overdue($user, $team),
            'invites' => self::invites($user, $team),
            'assigned' => self::assigned($user, $team),
        ];
    }

    /**
     * @return Builder<Task>
     */
    private static function unansweredQuery(User $user, Team|string|null $team = null): Builder
    {
        return self::query($user, $team)
            ->open()
            ->whereHas(
                'attendance',
                fn (Builder $attendance): Builder => $attendance
                    ->where('user_id', $user->getKey())
                    ->where('status', TaskAttendeeStatus::NeedsAction),
            );
    }
}
