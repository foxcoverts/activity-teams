<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\NewsPost;
use App\Models\User;
use App\Support\Mobile\NewsPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NewsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('viewAny', NewsPost::class);

        $presenter = new NewsPresenter($user);

        return response()->json($presenter->list($presenter->paginate()));
    }
}
