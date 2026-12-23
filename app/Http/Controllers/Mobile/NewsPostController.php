<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\NewsPost;
use App\Models\Team;
use App\Models\User;
use App\Support\MarkSubjectInboxRead;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\NewsPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class NewsPostController extends Controller
{
    public function __invoke(Request $request, Team $team, NewsPost $newsPost): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('view', $newsPost);

        if (! $newsPost->isLive()) {
            return redirect()->to(MobileUrl::fullSite($newsPost->memberUrl()));
        }

        resolve(MarkSubjectInboxRead::class)($user, $newsPost);

        $newsPost->loadMissing(['team', 'author']);

        return view('mobile.news-post', [
            'title' => (string) $newsPost->title,
            'tab' => 'more',
            'backUrl' => route('mobile.news'),
            'post' => (new NewsPresenter($user))->one($newsPost),
        ]);
    }
}
