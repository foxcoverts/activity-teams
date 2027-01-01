<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\CompleteDebriefAction;
use App\Actions\ConfirmAttendanceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\CompleteBookingDebriefRequest;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class CompleteBookingDebriefController extends Controller
{
    public function __invoke(
        CompleteBookingDebriefRequest $request,
        Booking $booking,
        CompleteDebriefAction $completeDebrief,
    ): RedirectResponse {
        $data = $request->validated();

        if ($data['intent'] === 'add_attendee') {
            $marks = $data['marks'] ?? [];
            $marks[(string) $data['add_user_id']] = ConfirmAttendanceAction::MARK_CONFIRM;
            unset($data['add_user_id'], $data['intent']);
            $data['marks'] = $marks;

            return to_route('mobile.booking.debrief', $booking)
                ->withInput($data)
                ->withFragment('confirm-attendance');
        }

        unset($data['add_user_id'], $data['intent']);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $completeDebrief($booking, $actor, $data);

        return to_route('mobile.booking', $booking)
            ->with('status', __('Debrief saved'));
    }
}
