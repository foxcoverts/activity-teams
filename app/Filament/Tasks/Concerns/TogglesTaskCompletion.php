<?php

namespace App\Filament\Tasks\Concerns;

use App\Models\Task;
use App\Support\MarkSubjectInboxRead;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Livewire\Attributes\On;

trait TogglesTaskCompletion
{
    public function toggleTaskComplete(string $taskId): void
    {
        $task = Task::query()->findOrFail($taskId);
        $user = auth()->user();

        abort_unless($user?->can('complete', $task) ?? false, 403);

        $wasCompleteOrCancelled = $task->isComplete() || $task->isCancelled();
        $task->toggleCompletion();

        if (! $wasCompleteOrCancelled && $task->fresh()->isComplete()) {
            resolve(MarkSubjectInboxRead::class)($user, $task);
        }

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
