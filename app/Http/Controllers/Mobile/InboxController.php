<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('mobile.inbox', [
            'title' => __('Inbox'),
            'tab' => 'inbox',
            'filamentUrl' => InboxResource::getUrl(panel: 'member'),
        ]);
    }
}
