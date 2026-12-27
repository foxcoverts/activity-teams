<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReopenTaskAction
{
    public function __invoke(Task $task, User $actor): void
    {
        $gate = Gate::forUser($actor);

        abort_unless($gate->check('update', $task) || $gate->check('complete', $task), 403);

        if (! $task->isComplete() && ! $task->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => __('This task cannot be reopened.'),
            ]);
        }

        $task->reopen();
    }
}
