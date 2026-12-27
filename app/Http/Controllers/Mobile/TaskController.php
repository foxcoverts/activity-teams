<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Task;
use App\Models\User;
use App\Support\MarkSubjectInboxRead;
use App\Support\MemberAssignedTasks;
use App\Support\MemberVisibleTasks;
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
            'backUrl' => $this->backUrl($request, $user, $task),
            'detail' => $detail,
        ]);
    }

    private function backUrl(Request $request, User $user, Task $task): string
    {
        $from = $request->query('from');

        if (! is_string($from) || $from === '') {
            return $this->tasksListUrl($user, $task);
        }

        $booking = Booking::query()->find($from);

        if (! $booking instanceof Booking || ! $user->can('view', $booking)) {
            return $this->tasksListUrl($user, $task);
        }

        if (! $task->bookings()->whereKey($booking->getKey())->exists()) {
            return $this->tasksListUrl($user, $task);
        }

        return route('mobile.booking', $booking);
    }

    private function tasksListUrl(User $user, Task $task): string
    {
        if (
            ! MemberAssignedTasks::includes($user, $task)
            && MemberVisibleTasks::includes($user, $task)
        ) {
            return route('mobile.tasks', ['scope' => 'all']);
        }

        return route('mobile.tasks');
    }
}
