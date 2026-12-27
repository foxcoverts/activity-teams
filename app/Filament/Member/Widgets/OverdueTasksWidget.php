<?php

namespace App\Filament\Member\Widgets;

use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Filament\Tasks\Concerns\TogglesTaskCompletion;
use App\Models\Task;

class OverdueTasksWidget extends DashboardSection
{
    use RespondsFromDashboard;
    use TogglesTaskCompletion {
        toggleTaskComplete as protected toggleTaskCompleteBase;
    }

    protected static ?int $sort = 4;

    protected string $view = 'filament.member.widgets.overdue-tasks';

    protected function sectionData(): array
    {
        return [
            ...$this->dashboard()->overdueTasks(),
            'tasksUrl' => TaskResource::getUrl('index'),
            'canToggle' => fn (Task $task): bool => (bool) (auth()->user()?->can('complete', $task)),
            'viewUrl' => TaskResource::viewUrl(...),
            'showTeam' => true,
        ];
    }

    public function toggleTaskComplete(string $taskId): void
    {
        $this->toggleTaskCompleteBase($taskId);
        $this->dispatch('dashboard-updated');
    }
}
