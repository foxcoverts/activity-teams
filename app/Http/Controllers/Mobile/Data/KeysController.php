<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mobile\KeysPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KeysController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json([
            'keys' => (new KeysPresenter($user))->list(),
        ]);
    }
}
