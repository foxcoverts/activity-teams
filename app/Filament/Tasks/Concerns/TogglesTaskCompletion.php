<?php

namespace App\Filament\Tasks\Concerns;

use App\Actions\ToggleTaskCompletionAction;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Livewire\Attributes\On;

trait TogglesTaskCompletion
{
    public function toggleTaskComplete(string $taskId): void
    {
        $task = Task::query()->findOrFail($taskId);
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        $wasCompleteOrCancelled = $task->isComplete() || $task->isCancelled();
        resolve(ToggleTaskCompletionAction::class)($task, $user);

        if (method_exists($this, 'flushCachedTableRecords')) {
            $this->flushCachedTableRecords();
        }

        $this->dispatch('task-status-changed', taskId: $taskId);

        Notification::make()
            ->success()
            ->title($wasCompleteOrCancelled ? __('Marked incomplete.') : __('Marked complete.'))
            ->actions([
                Action::make('undo')
                    ->label(__('Undo'))
                    ->button()
                    ->color('gray')
                    ->dispatchTo($this->getName(), 'undo-task-complete', [$taskId])
                    ->close(),
            ])
            ->send();
    }

    #[On('undo-task-complete')]
    public function undoTaskComplete(string $taskId): void
    {
        $this->toggleTaskComplete($taskId);
    }
}
