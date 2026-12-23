<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mobile\QualificationLines;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QualificationsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json([
            'qualifications' => QualificationLines::forUser($user),
        ]);
    }
}
