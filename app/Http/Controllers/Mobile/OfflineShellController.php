<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Non-personalised `/m` document the service worker precaches and serves when a
 * supported `/m` navigation cannot reach the network. It must never contain
 * session, CSRF or user data: the offline client fills it from IndexedDB.
 */
class OfflineShellController extends Controller
{
    public function __invoke(): Response
    {
        return response()
            ->view('mobile.offline', [
                'title' => __('Bookings'),
            ])
            ->header('Cache-Control', 'no-cache');
    }
}
