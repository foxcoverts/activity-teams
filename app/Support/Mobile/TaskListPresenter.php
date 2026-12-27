<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use App\Support\MemberAssignedTasks;
use App\Support\MemberVisibleTasks;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * JSON + view payload for `/m/tasks`.
 */
final readonly class TaskListPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return array<string, mixed>
     */
    public function list(Request $request): array
    {
        $scope = $request->query('scope') === 'all' ? 'all' : 'assigned';
        $team = $request->query('team');
        $teamId = is_string($team) && $team !== '' ? $team : null;
        $teams = MemberVisibleTasks::tasksEnabledTeams($this->viewer);
        $teamCount = $teams->count();

        $grouped = $scope === 'all'
            ? MemberVisibleTasks::grouped($this->viewer, $teamId)
            : MemberAssignedTasks::grouped($this->viewer, $teamId);

        $remainingKey = $scope === 'all' ? 'open' : 'assigned';
        $currentTeam = $teamId === null
            ? null
            : $teams->first(fn (Team $candidate): bool => (string) $candidate->getKey() === $teamId);

        return [
            'scope' => $scope,
            'team' => $teamId,
            'invites' => $this->rows($grouped['invites'], $scope === 'all'),
            'overdue' => $this->rows($grouped['overdue'], $scope === 'all'),
            'assigned' => $scope === 'assigned' ? $this->rows($grouped['assigned'], false) : [],
            'open' => $scope === 'all' ? $this->rows($grouped['open'], true) : [],
            'remaining_key' => $remainingKey,
            'filters' => [
                'active' => $scope === 'all' || $teamId !== null,
                'scope' => $scope,
                'team' => $teamId,
                'team_mode' => match (true) {
                    $teamCount <= 1 => 'hidden',
                    $teamCount <= 3 => 'group',
                    default => 'picker',
                },
                'team_label' => $currentTeam instanceof Team ? $currentTeam->name : __('All teams'),
                'teams' => $this->teamChoices($teams, $scope, $teamId),
                'scope_choices' => [
                    $this->choice(__('Assigned'), $this->url('assigned', $teamId), $scope === 'assigned'),
                    $this->choice(__('All'), $this->url('all', $teamId), $scope === 'all'),
                ],
                'all_teams' => $this->choice(__('All teams'), $this->url($scope, null), $teamId === null),
            ],
        ];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $tasks, bool $showAssignee = false): array
    {
        return $tasks
            ->map(fn (Task $task): array => $this->row($task, $showAssignee))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Task $task, bool $showAssignee = false): array
    {
        $task->loadMissing(['team', 'venue', 'attendance.user']);
        $timezone = $this->viewer->timezoneName();
        $response = $task->isAssignedTo($this->viewer) ? $task->attendance?->status : null;
        $assignee = $task->attendance?->user;

        return [
            'id' => (string) $task->getKey(),
            'summary' => (string) $task->summary,
            'due_label' => $task->due_at !== null
                ? localDate($task->due_at, $timezone)->isoFormat('ddd D MMM HH:mm')
                : null,
            'overdue' => $task->isOverdue(),
            'venue_name' => $task->venue?->name,
            'team_name' => $task->team?->name,
            'team_color' => $task->team?->brandColor()->getColor(),
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->getLabel(),
            'priority_color' => $task->priority->getColor(),
            'priority_icon' => $task->priority->getIcon(),
            'status' => $task->status->value,
            'status_label' => $task->status->getLabel(),
            'status_color' => $task->status->getColor(),
            'status_icon' => $task->status->getIcon(),
            'show_status' => $task->status === TaskStatus::InProcess,
            'response_label' => $response?->getLabel(),
            'response_color' => $response?->getColor(),
            'response_icon' => $response?->getIcon(),
            'assignee_label' => $showAssignee
                ? ($assignee instanceof User ? $assignee->name : __('Unassigned'))
                : null,
            'assignee_name' => $assignee instanceof User ? $assignee->name : null,
            'assignee_avatar_url' => $assignee instanceof User ? Avatars::userUrl($assignee, 64) : null,
            'can_complete' => $this->viewer->can('complete', $task),
            'complete_url' => route('mobile.task.complete', $task),
            'url' => route('mobile.task', $task),
            'external' => false,
        ];
    }

    /**
     * @param  Collection<int, Team>  $teams
     * @return list<array<string, mixed>>
     */
    private function teamChoices(Collection $teams, string $scope, ?string $teamId): array
    {
        return $teams
            ->map(fn (Team $team): array => [
                ...$this->choice(
                    (string) $team->name,
                    $this->url($scope, (string) $team->getKey()),
                    $teamId === (string) $team->getKey(),
                ),
                'avatar_url' => Avatars::teamUrl($team, 64),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{label: string, url: string, selected: bool}
     */
    private function choice(string $label, string $url, bool $selected): array
    {
        return [
            'label' => $label,
            'url' => $url,
            'selected' => $selected,
        ];
    }

    private function url(string $scope, ?string $teamId): string
    {
        return route('mobile.tasks', array_filter([
            'scope' => $scope === 'assigned' ? null : $scope,
            'team' => $teamId,
        ], filled(...)));
    }
}
