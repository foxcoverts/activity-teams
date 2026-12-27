<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StartTaskAction
{
    public function __invoke(Task $task, User $actor): void
    {
        Gate::forUser($actor)->authorize('complete', $task);

        if ($task->status !== TaskStatus::NeedsAction) {
            throw ValidationException::withMessages([
                'status' => __('This task cannot be started.'),
            ]);
        }

        $task->markStarted();
    }
}
