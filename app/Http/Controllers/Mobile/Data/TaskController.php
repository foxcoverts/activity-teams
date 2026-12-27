<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Support\Mobile\TaskDetailPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    public function __invoke(Request $request, Task $task): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('view', $task);

        return response()->json([
            'viewer' => ['id' => (string) $user->getKey()],
            'generated_at' => now()->toIso8601String(),
            'task' => (new TaskDetailPresenter($user))->one($task),
        ]);
    }
}
