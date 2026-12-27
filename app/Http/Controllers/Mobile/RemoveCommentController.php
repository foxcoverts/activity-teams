<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\RemoveCommentAction;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\User;
use App\Support\Mobile\CommentableDestination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RemoveCommentController extends Controller
{
    public function __invoke(Request $request, Comment $comment): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $comment->loadMissing('commentable');

        (new RemoveCommentAction)($comment, $user);

        return redirect()->to(CommentableDestination::afterWrite($comment))
            ->with('status', __('Removed'))
            ->with('mobile_comments_open', true);
    }
}
