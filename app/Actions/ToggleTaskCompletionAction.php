<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ToggleTaskCompletionAction
{
    public function __invoke(Task $task, User $actor): void
    {
        Gate::forUser($actor)->authorize('complete', $task);

        if ($task->isComplete() || $task->isCancelled()) {
            resolve(ReopenTaskAction::class)($task, $actor);

            return;
        }

        resolve(CompleteTaskAction::class)($task, $actor);
    }
}
