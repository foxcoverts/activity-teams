<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\StartTaskAction;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StartTaskController extends Controller
{
    public function __invoke(Request $request, Task $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            resolve(StartTaskAction::class)($task, $user);
        } catch (ValidationException $validationException) {
            return to_route('mobile.task', $task)
                ->withErrors($validationException->errors());
        }

        return to_route('mobile.task', $task)
            ->with('status', __('Task started.'));
    }
}
