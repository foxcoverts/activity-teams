<?php

namespace App\Filament\Member\Widgets;

use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Models\Task;

class NeedsResponseWidget extends DashboardSection
{
    use RespondsFromDashboard;

    protected static ?int $sort = 3;

    protected string $view = 'filament.member.widgets.needs-response';

    protected function sectionData(): array
    {
        return [
            ...$this->dashboard()->needsResponse(),
            'invitesUrl' => BookingResource::getUrl('index', ['tab' => 'invites']),
            'tasksUrl' => TaskResource::getUrl('index'),
            'viewTaskUrl' => fn (Task $task): string => TaskResource::viewUrl($task),
            'showTeam' => true,
        ];
    }
}
