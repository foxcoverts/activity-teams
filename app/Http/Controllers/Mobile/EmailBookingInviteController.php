<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\ResendBookingIcsAction;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Support\BookingCalendarEligibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmailBookingInviteController extends Controller
{
    public function __invoke(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('view', $booking);

        $user = $request->user();
        abort_unless($user instanceof User && BookingCalendarEligibility::allows($booking, $user), 403);

        resolve(ResendBookingIcsAction::class)($booking, $user, force: true, inviteWhenUnanswered: true);

        return to_route('mobile.booking', $booking)
            ->with('status', __('Booking details have been sent to your email address.'));
    }
}
