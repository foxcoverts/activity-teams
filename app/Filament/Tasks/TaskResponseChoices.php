<?php

namespace App\Filament\Tasks;

use App\Actions\RespondToTaskAssigneeAction;
use App\Enums\TaskAttendeeStatus;
use App\Filament\Member\Widgets\DashboardSection;
use App\Models\Task;
use App\Models\User;
use App\Support\Palette;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TaskResponseChoices
{
    /**
     * Accept / Decline actions for the signed-in assignee.
     *
     * @return array<int, Action>
     */
    public static function actions(): array
    {
        return [
            static::action(TaskAttendeeStatus::Accepted),
            static::action(TaskAttendeeStatus::Declined),
        ];
    }

    public static function action(TaskAttendeeStatus $status): Action
    {
        return Action::make(static::actionName($status))
            ->label(static::label($status))
            ->icon(static::icon($status))
            ->color(static::color($status))
            ->visible(fn (Task $record): bool => static::isAvailable($record, $status))
            ->authorize(fn (Task $record): bool => auth()->user()?->can('respondAsAssignee', $record) ?? false)
            ->action(function (Task $record, Action $action) use ($status): void {
                $user = auth()->user();

                if (! $user instanceof User) {
                    return;
                }

                $livewire = $action->getLivewire();
                $via = $livewire instanceof DashboardSection ? 'dashboard' : 'view';

                try {
                    resolve(RespondToTaskAssigneeAction::class)(
                        $record,
                        $user,
                        $status,
                        via: $via,
                    );
                } catch (ValidationException $validationException) {
                    Notification::make()
                        ->danger()
                        ->title(collect($validationException->errors())->flatten()->first() ?? $validationException->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title($status === TaskAttendeeStatus::Accepted
                        ? __('Task accepted')
                        : __('Task declined'))
                    ->send();

                $record->refresh()->unsetRelation('attendance');

                if ($via === 'dashboard') {
                    $livewire->dispatch('dashboard-updated');
                }
            });
    }

    public static function currentStatus(Task $record): TaskAttendeeStatus
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return TaskAttendeeStatus::NeedsAction;
        }

        $record->loadMissing([
            'attendance' => fn ($attendance) => $attendance->where('user_id', $user->getKey()),
        ]);

        return $record->attendance->status ?? TaskAttendeeStatus::NeedsAction;
    }

    public static function isAvailable(Task $record, TaskAttendeeStatus $status): bool
    {
        if ($record->isCancelled()) {
            return false;
        }

        return static::currentStatus($record) !== $status;
    }

    public static function actionName(TaskAttendeeStatus $status): string
    {
        return match ($status) {
            TaskAttendeeStatus::Accepted => 'respondTaskAccepted',
            TaskAttendeeStatus::Declined => 'respondTaskDeclined',
            default => throw new InvalidArgumentException('Unsupported task response.'),
        };
    }

    public static function label(TaskAttendeeStatus $status): string
    {
        return match ($status) {
            TaskAttendeeStatus::Accepted => __('Accept'),
            TaskAttendeeStatus::Declined => __('Decline'),
            default => $status->getLabel(),
        };
    }

    /**
     * @return string|array<int, string>
     */
    public static function color(TaskAttendeeStatus $status): string|array
    {
        return match ($status) {
            TaskAttendeeStatus::Accepted => Palette::positive(),
            TaskAttendeeStatus::Declined => Palette::destructive(),
            default => Palette::neutral(),
        };
    }

    public static function icon(TaskAttendeeStatus $status): Heroicon
    {
        return match ($status) {
            TaskAttendeeStatus::Accepted => Heroicon::CheckCircle,
            TaskAttendeeStatus::Declined => Heroicon::XCircle,
            default => Heroicon::OutlinedQuestionMarkCircle,
        };
    }
}
