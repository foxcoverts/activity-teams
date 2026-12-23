<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Fallback page the service worker precaches and shows when a navigation
 * cannot reach the network. It must never contain session, CSRF or user data.
 */
class OfflinePageController extends Controller
{
    public function __invoke(): Response
    {
        return response()
            ->view('pwa.offline')
            ->header('Cache-Control', 'no-cache');
    }
}
