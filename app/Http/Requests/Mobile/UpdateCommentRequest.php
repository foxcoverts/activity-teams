<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Models\Comment;
use App\Support\Mobile\CommentableDestination;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $comment = $this->route('comment');
        $user = $this->user();

        return $user !== null
            && $comment instanceof Comment
            && $user->can('update', $comment);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        $comment = $this->route('comment');

        if (! $comment instanceof Comment) {
            return parent::getRedirectUrl();
        }

        $comment->loadMissing('commentable');

        return CommentableDestination::afterWrite($comment, ['edit' => (string) $comment->getKey()]);
    }
}
