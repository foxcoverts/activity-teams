<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\ToggleTaskCompletionAction;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ToggleTaskCompletionController extends Controller
{
    public function __invoke(Request $request, Task $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $wasCompleteOrCancelled = $task->isComplete() || $task->isCancelled();

        try {
            resolve(ToggleTaskCompletionAction::class)($task, $user);
        } catch (ValidationException $validationException) {
            return back()
                ->withErrors($validationException->errors());
        }

        return back()
            ->with('status', $wasCompleteOrCancelled ? __('Marked incomplete.') : __('Marked complete.'));
    }
}
