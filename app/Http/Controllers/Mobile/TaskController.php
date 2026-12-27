<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Support\MarkSubjectInboxRead;
use App\Support\Mobile\TaskDetailPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    public function __invoke(Request $request, Task $task): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('view', $task);

        resolve(MarkSubjectInboxRead::class)($user, $task);

        $detail = (new TaskDetailPresenter($user))->one($task);

        return view('mobile.task', [
            'title' => $detail['summary'],
            'tab' => 'more',
            'backUrl' => route('mobile.tasks'),
            'detail' => $detail,
        ]);
    }
}
