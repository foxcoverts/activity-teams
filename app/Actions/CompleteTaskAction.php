<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Task;
use App\Models\User;
use App\Support\MarkSubjectInboxRead;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CompleteTaskAction
{
    public function __invoke(Task $task, User $actor): void
    {
        Gate::forUser($actor)->authorize('complete', $task);

        if ($task->isComplete() || $task->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => __('This task cannot be completed.'),
            ]);
        }

        $task->markCompleted();
        resolve(MarkSubjectInboxRead::class)($actor, $task);
    }
}
