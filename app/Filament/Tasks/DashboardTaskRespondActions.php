<?php

namespace App\Filament\Tasks;

use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;

class DashboardTaskRespondActions
{
    public static function make(?Task $task = null, mixed $livewire = null): ActionGroup
    {
        $arguments = $task !== null
            ? ['task' => (string) $task->getKey()]
            : [];

        $actions = array_map(
            function (Action $action) use ($arguments, $task, $livewire): Action {
                if ($arguments !== []) {
                    $action = $action($arguments);
                }

                if ($task !== null) {
                    $action->record($task);
                }

                if ($livewire !== null) {
                    $action->livewire($livewire);
                }

                return $action;
            },
            TaskResponseChoices::actions(),
        );

        $group = ActionGroup::make($actions)
            ->label(__('Respond'))
            ->color('primary')
            ->icon(Heroicon::OutlinedQuestionMarkCircle)
            ->button()
            ->dropdownTeleport();

        if ($task !== null) {
            $group->record($task);
        }

        if ($livewire !== null) {
            $group->livewire($livewire);
        }

        return $group;
    }
}
