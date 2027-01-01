<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\CompleteDebriefAction;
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
        unset($data['intent']);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $completeDebrief($booking, $actor, $data);

        return to_route('mobile.booking', $booking)
            ->with('status', __('Debrief saved'));
    }
}
