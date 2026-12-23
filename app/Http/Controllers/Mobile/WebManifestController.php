<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Web app manifest for installing `/m`. The `id` must stay `/m`: browsers use it
 * to recognise an installed app, so changing it would orphan existing installs.
 */
class WebManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()
            ->json([
                'id' => '/m',
                'name' => (string) config('mobile.app_name'),
                'short_name' => (string) config('mobile.app_short_name'),
                'start_url' => '/m',
                'scope' => '/m',
                'display' => 'standalone',
                'theme_color' => '#18181b',
                'background_color' => '#09090b',
                'icons' => [
                    ['src' => '/android-chrome-192x192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/android-chrome-512x512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/icon-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                    ['src' => '/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
                ],
            ], options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ->header('Content-Type', 'application/manifest+json')
            ->header('Cache-Control', 'no-cache');
    }
}
