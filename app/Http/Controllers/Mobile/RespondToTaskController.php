<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\RespondToTaskAssigneeAction;
use App\Enums\TaskAttendeeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\RespondToTaskRequest;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class RespondToTaskController extends Controller
{
    public function __invoke(RespondToTaskRequest $request, Task $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            resolve(RespondToTaskAssigneeAction::class)(
                $task,
                $user,
                TaskAttendeeStatus::from($request->validated('response')),
                via: 'mobile',
            );
        } catch (ValidationException $validationException) {
            return to_route('mobile.task', $task)
                ->withErrors($validationException->errors());
        }

        return to_route('mobile.task', $task)
            ->with('status', __('Response updated'));
    }
}
