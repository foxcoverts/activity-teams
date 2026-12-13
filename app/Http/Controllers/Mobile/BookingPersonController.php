<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Support\Mobile\BookingDetailPresenter;
use App\Support\Mobile\BookingPersonAccess;
use App\Support\Mobile\BookingPersonPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookingPersonController extends Controller
{
    public function __invoke(Request $request, Booking $booking, User $user): View
    {
        Gate::authorize('view', $booking);

        $viewer = $request->user();
        abort_unless($viewer instanceof User, 403);

        $detailPresenter = new BookingDetailPresenter($viewer);
        abort_unless($detailPresenter->canSeeGuestList($booking), 403);

        $access = new BookingPersonAccess($viewer, $booking, $user);
        abort_unless($access->attendance() !== null, 404);
        abort_unless($access->mayOpen(), 403);

        $person = new BookingPersonPresenter($viewer);

        return view('mobile.booking-person', [
            'title' => $user->name,
            'tab' => 'bookings',
            'backUrl' => route('mobile.booking', $booking),
            'booking' => $booking,
            'person' => $user,
            'detail' => $person->one($booking, $user),
        ]);
    }
}
