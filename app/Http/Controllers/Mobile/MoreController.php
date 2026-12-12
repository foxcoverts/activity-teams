<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Pages\Logbook;
use App\Filament\Member\Pages\ReportIncident;
use App\Filament\Member\Resources\Keys\KeyResource as MemberKeyResource;
use App\Filament\Member\Resources\NewsPosts\NewsPostResource;
use App\Filament\Member\Resources\Qualifications\QualificationResource;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MoreController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('mobile.more', [
            'title' => __('More'),
            'tab' => 'more',
            'rows' => [
                [
                    'label' => __('Report an incident'),
                    'url' => ReportIncident::getUrl(panel: 'member'),
                    'external' => true,
                ],
                [
                    'label' => __('News'),
                    'url' => NewsPostResource::getUrl(panel: 'member'),
                    'external' => true,
                ],
                [
                    'label' => __('Tasks'),
                    'url' => TaskResource::getUrl(panel: 'member'),
                    'external' => true,
                ],
                [
                    'label' => __('Logbook'),
                    'url' => Logbook::getUrl(panel: 'member'),
                    'external' => true,
                ],
                [
                    'label' => __('My keys'),
                    'url' => MemberKeyResource::getUrl(panel: 'member'),
                    'external' => true,
                ],
                [
                    'label' => __('Qualifications'),
                    'url' => QualificationResource::getUrl(panel: 'member'),
                    'external' => true,
                ],
                [
                    'label' => __('Settings'),
                    'url' => route('mobile.settings'),
                    'external' => false,
                ],
                [
                    'label' => __('View full site'),
                    'url' => route('mobile.full-site'),
                    'external' => true,
                ],
            ],
        ]);
    }
}
