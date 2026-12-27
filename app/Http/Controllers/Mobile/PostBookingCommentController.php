<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\PostCommentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\PostCommentRequest;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class PostBookingCommentController extends Controller
{
    public function __invoke(PostCommentRequest $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $comment = (new PostCommentAction)($booking, $user, $request->validated('body'));
        } catch (ValidationException $validationException) {
            return redirect()->to(route('mobile.booking', $booking).'#comments')
                ->withErrors($validationException->errors())
                ->withInput();
        }

        return redirect()->to(route('mobile.booking', $booking).'#comment-'.$comment->getKey())
            ->with('status', __('Comment posted.'))
            ->with('mobile_comments_open', true);
    }
}
