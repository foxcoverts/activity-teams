<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\ConfirmAttendanceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\ConfirmBookingAttendanceRequest;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class ConfirmBookingAttendanceController extends Controller
{
    public function __invoke(
        ConfirmBookingAttendanceRequest $request,
        Booking $booking,
        ConfirmAttendanceAction $confirmAttendance,
    ): RedirectResponse {
        $data = $request->validated();

        if ($data['intent'] === 'add_attendee') {
            $marks = $data['marks'] ?? [];
            $marks[(string) $data['add_user_id']] = ConfirmAttendanceAction::MARK_CONFIRM;
            unset($data['add_user_id'], $data['intent']);
            $data['marks'] = $marks;

            return to_route('mobile.booking.rollcall', $booking)->withInput($data);
        }

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $confirmAttendance($booking, $actor, $data['marks'] ?? []);

        return to_route('mobile.booking', $booking)
            ->with('status', __('Attendance updated'));
    }
}
