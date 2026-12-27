<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Models\Booking;
use App\Models\Comment;
use Illuminate\Foundation\Http\FormRequest;

class PostCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('booking');
        $user = $this->user();

        return $user !== null
            && $booking instanceof Booking
            && $user->can('create', [Comment::class, $booking]);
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
