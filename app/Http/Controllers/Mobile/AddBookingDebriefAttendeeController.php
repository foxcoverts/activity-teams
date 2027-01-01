<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\ConfirmAttendanceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\AddBookingDebriefAttendeeRequest;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;

class AddBookingDebriefAttendeeController extends Controller
{
    public function __invoke(
        AddBookingDebriefAttendeeRequest $request,
        Booking $booking,
    ): RedirectResponse {
        $data = $request->validated();
        $marks = $data['marks'] ?? [];
        $marks[(string) $data['add_user_id']] = ConfirmAttendanceAction::MARK_CONFIRM;
        unset($data['add_user_id'], $data['marks']);
        $data['marks'] = $marks;

        return to_route('mobile.booking.debrief', $booking)
            ->withInput($data)
            ->withFragment('confirm-attendance');
    }
}
