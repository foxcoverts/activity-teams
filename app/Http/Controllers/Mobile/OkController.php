<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reconnect probe. Confirms the session is still the same person before the phone client
 * reconciles offline data, and hands back a fresh CSRF token for the acknowledgement sync.
 */
class OkController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'viewer' => ['id' => (string) $request->user()?->getKey()],
            'csrf_token' => $request->session()->token(),
        ]);
    }
}
