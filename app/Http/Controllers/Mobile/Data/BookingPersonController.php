<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Mobile\Concerns\ResolvesBookingPerson;
use App\Models\Booking;
use App\Models\User;
use App\Support\Mobile\BookingPersonPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Offline snapshot of one guest-list person for the viewer's device. Separate from the
 * online page: the person must be warmable (rota booking today or tomorrow and at least
 * one permitted section), not openable right now.
 */
class BookingPersonController extends Controller
{
    use ResolvesBookingPerson;

    public function __invoke(Request $request, Booking $booking, User $user): JsonResponse
    {
        $access = $this->bookingPersonAccess($request, $booking, $user);
        abort_unless($access->mayWarm(), 403);

        return response()->json([
            'viewer' => ['id' => (string) $access->viewer->getKey()],
            'generated_at' => now()->toIso8601String(),
            'person' => (new BookingPersonPresenter($access->viewer))->snapshot($booking, $user),
        ]);
    }
}
