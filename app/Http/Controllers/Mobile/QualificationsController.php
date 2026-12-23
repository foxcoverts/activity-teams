<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Resources\Qualifications\QualificationResource;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\QualificationLines;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class QualificationsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return view('mobile.qualifications', [
            'title' => __('Qualifications'),
            'tab' => 'more',
            'backUrl' => route('mobile.more'),
            'qualifications' => QualificationLines::forUser($user),
            'filamentUrl' => MobileUrl::fullSite(QualificationResource::getUrl(panel: 'member')),
        ]);
    }
}
