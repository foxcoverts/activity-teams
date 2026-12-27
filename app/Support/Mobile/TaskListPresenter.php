<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Models\Task;
use App\Models\User;
use App\Support\MemberAssignedTasks;
use Illuminate\Support\Collection;

/**
 * JSON + view payload for `/m/tasks`: the signed-in member's active assignments.
 */
final readonly class TaskListPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return array{
     *     invites: list<array<string, mixed>>,
     *     overdue: list<array<string, mixed>>,
     *     assigned: list<array<string, mixed>>
     * }
     */
    public function list(): array
    {
        $grouped = MemberAssignedTasks::grouped($this->viewer);

        return [
            'invites' => $this->rows($grouped['invites']),
            'overdue' => $this->rows($grouped['overdue']),
            'assigned' => $this->rows($grouped['assigned']),
        ];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $tasks): array
    {
        return $tasks
            ->map(fn (Task $task): array => $this->row($task))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Task $task): array
    {
        $task->loadMissing(['team', 'venue', 'attendance']);
        $timezone = $this->viewer->timezoneName();
        $response = $task->isAssignedTo($this->viewer) ? $task->attendance?->status : null;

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
            'response_label' => $response?->getLabel(),
            'response_color' => $response?->getColor(),
            'can_complete' => $this->viewer->can('complete', $task),
            'complete_url' => route('mobile.task.complete', $task),
            'status' => $task->status->value,
            'url' => route('mobile.task', $task),
            'external' => false,
        ];
    }
}
