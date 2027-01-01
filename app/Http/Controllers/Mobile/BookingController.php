<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Support\BookingActionAvailability;
use App\Support\MarkSubjectInboxRead;
use App\Support\Mobile\BookingDetailPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookingController extends Controller
{
    public function __invoke(Request $request, Booking $booking): View
    {
        Gate::authorize('view', $booking);

        $user = $request->user();
        resolve(MarkSubjectInboxRead::class)($user, $booking);

        $booking->loadMissing([
            'activity',
            'audience',
            'team',
            'venue',
            'attendees',
            'leadInstructor',
        ]);

        $presenter = new BookingDetailPresenter($user);

        return view('mobile.booking', [
            'title' => $booking->activityTitle(),
            'tab' => 'bookings',
            'backUrl' => route('mobile.bookings'),
            'booking' => $booking,
            'detail' => $presenter->one($booking),
            'canSeeGuestList' => $presenter->canSeeGuestList($booking),
            'canSeeLeadNotes' => $presenter->canSeeLeadNotes($booking),
            'canConfirmAttendance' => BookingActionAvailability::confirmAttendance($booking, $user),
            'canCompleteDebrief' => BookingActionAvailability::completeDebrief($booking, $user),
        ]);
    }
}
