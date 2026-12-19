<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Mobile\Concerns\ResolvesBookingPerson;
use App\Models\Booking;
use App\Models\User;
use App\Support\Mobile\BookingPersonPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookingPersonController extends Controller
{
    use ResolvesBookingPerson;

    public function __invoke(Request $request, Booking $booking, User $user): View
    {
        $access = $this->bookingPersonAccess($request, $booking, $user);
        abort_unless($access->mayOpen(), 403);

        $person = new BookingPersonPresenter($access->viewer);

        return view('mobile.booking-person', [
            'title' => $user->name,
            'tab' => 'bookings',
            'backUrl' => route('mobile.booking', $booking),
            'booking' => $booking,
            'person' => $user,
            'detail' => $person->one($booking, $user),
            'acknowledged' => $this->acknowledgedMirror($request, $access->viewer, $user),
        ]);
    }

    /**
     * The acknowledgement just confirmed on this page, so the device can mirror it locally with
     * its real expiry. Only ever the one the form just recorded — never prefetched grants.
     *
     * @return ?array{viewer: string, subject: string, section: string, acknowledged_at: string, expires_at: string, server_now: string}
     */
    private function acknowledgedMirror(Request $request, User $viewer, User $subject): ?array
    {
        $flash = $request->session()->get('mobile_acknowledged');

        if (! is_array($flash) || ($flash['subject'] ?? null) !== (string) $subject->getKey()) {
            return null;
        }

        return [
            'viewer' => (string) $viewer->getKey(),
            'subject' => (string) $subject->getKey(),
            'section' => (string) ($flash['section'] ?? ''),
            'acknowledged_at' => (string) ($flash['acknowledged_at'] ?? ''),
            'expires_at' => (string) ($flash['expires_at'] ?? ''),
            'server_now' => now()->toIso8601String(),
        ];
    }
}
