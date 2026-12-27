<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Support\Mobile\TaskListPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TasksController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('viewAny', Task::class);

        return response()->json([
            'viewer' => ['id' => (string) $user->getKey()],
            'generated_at' => now()->toIso8601String(),
            ...(new TaskListPresenter($user))->list($request),
        ]);
    }
}
