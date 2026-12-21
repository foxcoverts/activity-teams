<?php

declare(strict_types=1);

namespace App\Filament\Teams\Widgets;

use App\Filament\Member\Widgets\NeedsResponseWidget as MemberNeedsResponseWidget;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Filament\Teams\Widgets\Concerns\ScopedToTeam;
use App\Models\Task;

class NeedsResponseWidget extends MemberNeedsResponseWidget
{
    use ScopedToTeam;

    protected function sectionData(): array
    {
        return [
            ...parent::sectionData(),
            'invitesUrl' => BookingResource::getUrl('index', ['tab' => 'invites']),
            'tasksUrl' => TaskResource::getUrl('index'),
            'viewTaskUrl' => fn (Task $task): string => TaskResource::getUrl('view', ['record' => $task]),
            'showTeam' => false,
        ];
    }
}
