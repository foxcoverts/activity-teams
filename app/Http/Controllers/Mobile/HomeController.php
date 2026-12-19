<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mobile\MobileHomePresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $presenter = new MobileHomePresenter($user);

        return view('mobile.home', [
            'title' => __('Home'),
            'tab' => 'home',
            'presenter' => $presenter,
            ...$presenter->sections(),
        ]);
    }
}
