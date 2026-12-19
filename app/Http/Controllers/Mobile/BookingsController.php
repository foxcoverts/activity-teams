<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Http\Controllers\Controller;
use App\Support\Mobile\MemberBookingAgenda;
use App\Support\Mobile\MobileUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookingsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $bookings = (new MemberBookingAgenda($user))->rota();

        return view('mobile.bookings', [
            'title' => __('Bookings'),
            'tab' => 'bookings',
            'bookings' => $bookings,
            'filamentUrl' => MobileUrl::fullSite(BookingResource::getUrl(panel: 'member')),
        ]);
    }
}
