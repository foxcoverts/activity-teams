<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TaskAttendeeStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\Mobile\SelectOption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tasks a member can view across current tasks-enabled memberships.
 * Assigned lists stay on {@see MemberAssignedTasks}.
 */
final class MemberVisibleTasks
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
            ->with(['team', 'venue', 'attendance.user']);
    }

    public static function includes(User $user, Task $task): bool
    {
        return self::query($user)
            ->open()
            ->whereKey($task->getKey())
            ->exists();
    }

    /**
     * Current memberships on teams with Tasks enabled. System admin alone does not add teams.
     *
     * @return Collection<int, Team>
     */
    public static function tasksEnabledTeams(User $user): Collection
    {
        return $user->teams()
            ->where('features->tasks', true)
            ->orderBy('teams.name')
            ->get();
    }

    /**
     * @return list<SelectOption>
     */
    public static function teamOptions(User $user): array
    {
        return self::tasksEnabledTeams($user)
            ->map(fn (Team $team): SelectOption => new SelectOption(
                value: (string) $team->getKey(),
                label: (string) $team->name,
                avatarUrl: Avatars::teamUrl($team, 64),
                color: $team->brandColor()->getColor(),
            ))
            ->values()
            ->all();
    }

    /**
     * Open in-scope tasks whose due time has passed, including unassigned and teammates' work.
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
     * The viewer's unanswered invites that are not yet overdue.
     *
     * @return Collection<int, Task>
     */
    public static function invites(User $user, Team|string|null $team = null): Collection
    {
        return MemberAssignedTasks::invites($user, $team);
    }

    /**
     * Remaining open in-scope tasks after overdue and the viewer's invites.
     *
     * @return Collection<int, Task>
     */
    public static function open(User $user, Team|string|null $team = null): Collection
    {
        $exclude = self::overdue($user, $team)
            ->pluck('id')
            ->merge(self::invites($user, $team)->pluck('id'));

        return self::query($user, $team)
            ->open()
            ->when($exclude->isNotEmpty(), fn (Builder $query) => $query->whereKeyNot($exclude->all()))
            ->orderedForList()
            ->get();
    }

    /**
     * @return array{
     *     overdue: Collection<int, Task>,
     *     invites: Collection<int, Task>,
     *     open: Collection<int, Task>
     * }
     */
    public static function grouped(User $user, Team|string|null $team = null): array
    {
        return [
            'overdue' => self::overdue($user, $team),
            'invites' => self::invites($user, $team),
            'open' => self::open($user, $team),
        ];
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public static function constrainAssignments(Builder $query, User $user): Builder
    {
        return $query->whereHas(
            'attendance',
            fn (Builder $attendance): Builder => $attendance
                ->where('user_id', $user->getKey())
                ->whereIn('status', array_map(
                    fn (TaskAttendeeStatus $status): string => $status->value,
                    TaskAttendeeStatus::activeAssignments(),
                )),
        );
    }
}
