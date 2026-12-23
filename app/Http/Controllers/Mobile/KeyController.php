<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Key;
use App\Models\User;
use App\Support\Mobile\KeysPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class KeyController extends Controller
{
    public function __invoke(Request $request, Key $key): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $presenter = new KeysPresenter($user);
        abort_unless($presenter->holds($key), 404);

        return view('mobile.key', [
            'title' => (string) $key->name,
            'tab' => 'more',
            'backUrl' => route('mobile.keys'),
            'key' => $presenter->one($key),
        ]);
    }
}
