<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Support\Mobile\BookingAgendaPresenter;
use App\Support\Mobile\MemberBookingAgenda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $bookings = (new MemberBookingAgenda($user))->rota();

        return response()->json([
            'bookings' => (new BookingAgendaPresenter($user))->collection($bookings),
        ]);
    }
}
