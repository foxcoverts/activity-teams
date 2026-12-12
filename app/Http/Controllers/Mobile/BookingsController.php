<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BookingsController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('mobile.bookings', [
            'title' => __('Bookings'),
            'tab' => 'bookings',
            'filamentUrl' => BookingResource::getUrl(panel: 'member'),
        ]);
    }
}
