<?php

declare(strict_types=1);

namespace App\Http\Controllers\Mobile\Concerns;

use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Support\Mobile\BookingDetailPresenter;
use App\Support\Mobile\BookingPersonAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

trait ResolvesBookingPerson
{
    /**
     * Checks shared by the person page and its offline snapshot: the viewer may view the
     * booking and its guest list (403), and the person is on the guest list they see (404).
     */
    protected function bookingPersonAccess(Request $request, Booking $booking, User $person): BookingPersonAccess
    {
        Gate::authorize('view', $booking);

        $viewer = $request->user();
        abort_unless($viewer instanceof User, 403);

        $detail = new BookingDetailPresenter($viewer);
        abort_unless($detail->canSeeGuestList($booking), 403);

        $access = new BookingPersonAccess($viewer, $booking, $person);
        abort_unless($access->attendance() instanceof BookingAttendance, 404);
        abort_unless($detail->guestListIncludes($booking, $person), 404);

        return $access;
    }
}
