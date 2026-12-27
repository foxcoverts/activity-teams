<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\PostCommentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\PostTaskCommentRequest;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class PostTaskCommentController extends Controller
{
    public function __invoke(PostTaskCommentRequest $request, Task $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $comment = (new PostCommentAction)($task, $user, $request->validated('body'));
        } catch (ValidationException $validationException) {
            return redirect()->to(route('mobile.task', $task).'#comments')
                ->withErrors($validationException->errors())
                ->withInput();
        }

        return redirect()->to(route('mobile.task', $task).'#comment-'.$comment->getKey())
            ->with('status', __('Comment posted.'))
            ->with('mobile_comments_open', true);
    }
}
