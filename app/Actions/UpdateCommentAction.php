<?php

namespace App\Actions;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class UpdateCommentAction
{
    public function __invoke(Comment $comment, User $viewer, string $body): Comment
    {
        abort_unless($viewer->can('update', $comment), 403);

        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages([
                'body' => __('Enter a comment.'),
            ]);
        }

        $comment->update(['body' => $body]);

        return $comment->refresh();
    }
}
