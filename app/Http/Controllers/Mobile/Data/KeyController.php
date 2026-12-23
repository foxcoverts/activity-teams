<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\Key;
use App\Models\User;
use App\Support\Mobile\KeysPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KeyController extends Controller
{
    public function __invoke(Request $request, Key $key): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $presenter = new KeysPresenter($user);
        abort_unless($presenter->holds($key), 404);

        return response()->json([
            'key' => $presenter->one($key),
        ]);
    }
}
