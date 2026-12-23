<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Resources\Keys\KeyResource;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mobile\KeysPresenter;
use App\Support\Mobile\MobileUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class KeysController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return view('mobile.keys', [
            'title' => __('My keys'),
            'tab' => 'more',
            'backUrl' => route('mobile.more'),
            'keys' => (new KeysPresenter($user))->list(),
            'filamentUrl' => MobileUrl::fullSite(KeyResource::getUrl(panel: 'member')),
        ]);
    }
}
