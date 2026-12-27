<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\ResendTaskIcsAction;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskCalendarEligibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmailTaskInviteController extends Controller
{
    public function __invoke(Request $request, Task $task): RedirectResponse
    {
        Gate::authorize('view', $task);

        $user = $request->user();
        abort_unless($user instanceof User && TaskCalendarEligibility::allows($task, $user), 403);

        resolve(ResendTaskIcsAction::class)($task, $user, force: true);

        return to_route('mobile.task', $task)
            ->with('status', __('Task details have been sent to your email address.'));
    }
}
