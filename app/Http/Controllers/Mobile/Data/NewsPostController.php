<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\NewsPost;
use App\Models\Team;
use App\Models\User;
use App\Support\Mobile\NewsPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NewsPostController extends Controller
{
    public function __invoke(Request $request, Team $team, NewsPost $newsPost): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('view', $newsPost);
        abort_unless($newsPost->isLive(), 404);

        $newsPost->loadMissing(['team', 'author']);

        return response()->json([
            'post' => (new NewsPresenter($user))->one($newsPost),
        ]);
    }
}
