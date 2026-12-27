<?php

declare(strict_types=1);

namespace App\Filament\Member\Resources\Tasks\Pages;

use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Filament\Tasks\Concerns\TogglesTaskCompletion;
use App\Models\Task;
use App\Models\User;
use App\Support\MemberVisibleTasks;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListTasks extends ListRecords
{
    use TogglesTaskCompletion;

    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'assigned' => Tab::make(__('Assigned'))
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<Task> $query */
                    $user = auth()->user();

                    if (! $user instanceof User) {
                        return $query->whereRaw('0 = 1');
                    }

                    return MemberVisibleTasks::constrainAssignments($query, $user);
                }),
            'all' => Tab::make(__('All')),
        ];
    }
}
