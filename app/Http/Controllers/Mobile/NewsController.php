<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\NewsPost;
use App\Models\User;
use App\Support\Mobile\NewsPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NewsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('viewAny', NewsPost::class);

        $presenter = new NewsPresenter($user);

        return view('mobile.news', [
            'title' => __('News'),
            'tab' => 'more',
            'backUrl' => route('mobile.more'),
            ...$presenter->list($presenter->paginate()),
        ]);
    }
}
