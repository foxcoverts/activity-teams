<?php

namespace App\Filament\Tasks;

use App\Enums\TaskAttendeeStatus;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;

class TaskViewRespondActions
{
    public static function make(): ActionGroup
    {
        return ActionGroup::make(TaskResponseChoices::actions())
            ->label(fn (mixed $livewire): string => static::status($livewire)->getLabel())
            ->icon(fn (mixed $livewire): Heroicon => static::status($livewire)->getIcon())
            ->color(fn (mixed $livewire): array => static::status($livewire)->getColor())
            ->button()
            ->visible(function (mixed $livewire): bool {
                $record = static::record($livewire);
                $user = auth()->user();

                return $record instanceof Task
                    && ! $record->isCancelled()
                    && $user instanceof User
                    && $user->can('respondAsAssignee', $record);
            });
    }

    private static function status(mixed $livewire): TaskAttendeeStatus
    {
        $record = static::record($livewire);

        return $record instanceof Task
            ? TaskResponseChoices::currentStatus($record)
            : TaskAttendeeStatus::NeedsAction;
    }

    private static function record(mixed $livewire): mixed
    {
        return is_object($livewire) && method_exists($livewire, 'getRecord')
            ? $livewire->getRecord()
            : null;
    }
}
