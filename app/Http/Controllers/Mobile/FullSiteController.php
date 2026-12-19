<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Pages\Dashboard;
use App\Http\Controllers\Controller;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\StickyFullSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FullSiteController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        StickyFullSite::enable();

        $target = MobileUrl::internalTarget($request->string('to')->toString());

        return redirect()->to($target ?? Dashboard::getUrl(panel: 'member'));
    }
}
