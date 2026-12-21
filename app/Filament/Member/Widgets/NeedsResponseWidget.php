<?php

declare(strict_types=1);

namespace App\Filament\Member\Widgets;

use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Filament\Member\Resources\Tasks\TaskResource;

class NeedsResponseWidget extends DashboardSection
{
    use RespondsFromDashboard;

    protected static ?int $sort = 4;

    protected string $view = 'filament.member.widgets.needs-response';

    protected function sectionData(): array
    {
        return [
            ...$this->dashboard()->needsResponse(),
            'invitesUrl' => BookingResource::getUrl('index', ['tab' => 'invites']),
            'tasksUrl' => TaskResource::getUrl('index'),
            'viewTaskUrl' => TaskResource::viewUrl(...),
            'showTeam' => true,
        ];
    }
}
