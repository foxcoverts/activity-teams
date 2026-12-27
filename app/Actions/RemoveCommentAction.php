<?php

namespace App\Actions;

use App\Models\Comment;
use App\Models\User;

class RemoveCommentAction
{
    public function __invoke(Comment $comment, User $viewer): void
    {
        if ($comment->trashed()) {
            abort_unless($viewer->can('forceDelete', $comment), 403);
            $comment->forceDelete();

            return;
        }

        abort_unless($viewer->can('delete', $comment), 403);
        $comment->delete();
    }
}
