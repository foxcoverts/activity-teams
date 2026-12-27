<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Models\Comment;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;

class PostTaskCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');
        $user = $this->user();

        return $user !== null
            && $task instanceof Task
            && $user->can('create', [Comment::class, $task]);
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
}
