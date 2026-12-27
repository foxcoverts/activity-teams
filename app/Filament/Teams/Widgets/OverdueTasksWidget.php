<?php

declare(strict_types=1);

namespace App\Filament\Teams\Widgets;

use App\Filament\Member\Widgets\OverdueTasksWidget as MemberOverdueTasksWidget;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Filament\Teams\Widgets\Concerns\ScopedToTeam;
use App\Models\Task;

class OverdueTasksWidget extends MemberOverdueTasksWidget
{
    use ScopedToTeam;

    protected function sectionData(): array
    {
        return [
            ...parent::sectionData(),
            'tasksUrl' => TaskResource::getUrl('index'),
            'viewUrl' => fn (Task $task): string => TaskResource::getUrl('view', ['record' => $task]),
            'showTeam' => false,
        ];
    }
}
