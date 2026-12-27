<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Support\Mobile\TaskListPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TasksController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('viewAny', Task::class);

        return view('mobile.tasks', [
            'title' => __('Tasks'),
            'tab' => 'more',
            'backUrl' => route('mobile.more'),
            ...(new TaskListPresenter($user))->list($request),
        ]);
    }
}
