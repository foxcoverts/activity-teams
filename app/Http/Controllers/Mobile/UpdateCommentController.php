<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\UpdateCommentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\UpdateCommentRequest;
use App\Models\Comment;
use App\Models\User;
use App\Support\Mobile\CommentableDestination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class UpdateCommentController extends Controller
{
    public function __invoke(UpdateCommentRequest $request, Comment $comment): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $comment->loadMissing('commentable');

        try {
            (new UpdateCommentAction)($comment, $user, $request->validated('body'));
        } catch (ValidationException $validationException) {
            return redirect()->to(CommentableDestination::afterWrite($comment, ['edit' => (string) $comment->getKey()]))
                ->withErrors($validationException->errors())
                ->withInput();
        }

        return redirect()->to(CommentableDestination::afterWrite($comment))
            ->with('status', __('Comment updated.'))
            ->with('mobile_comments_open', true);
    }
}
