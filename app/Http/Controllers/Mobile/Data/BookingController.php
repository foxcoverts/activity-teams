<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Support\Mobile\BookingDetailPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookingController extends Controller
{
    public function __invoke(Request $request, Booking $booking): JsonResponse
    {
        Gate::authorize('view', $booking);

        $booking->loadMissing([
            'activity',
            'audience',
            'team',
            'venue',
            'attendees',
            'leadInstructor',
        ]);

        return response()->json([
            'booking' => (new BookingDetailPresenter($request->user()))->one($booking),
        ]);
    }
}
