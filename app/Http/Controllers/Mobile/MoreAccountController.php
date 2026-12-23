<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Auth\EditProfile;
use App\Filament\Member\Pages\Feeds;
use App\Filament\Member\Pages\NotificationSettings;
use App\Filament\Member\Pages\Security;
use App\Filament\Member\Pages\YourData;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MoreAccountController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('mobile.more', [
            'title' => __('Account'),
            'tab' => 'more',
            'backUrl' => route('mobile.more'),
            'rows' => [
                [
                    'label' => EditProfile::getNavigationLabel(),
                    'url' => EditProfile::getUrl(panel: 'member'),
                    'icon' => 'heroicon-o-user',
                    'external' => true,
                ],
                [
                    'label' => Feeds::getNavigationLabel(),
                    'url' => Feeds::getUrl(panel: 'member'),
                    'icon' => 'heroicon-o-rss',
                    'external' => true,
                ],
                [
                    'label' => NotificationSettings::getNavigationLabel(),
                    'url' => NotificationSettings::getUrl(panel: 'member'),
                    'icon' => 'heroicon-o-bell',
                    'external' => true,
                ],
                [
                    'label' => Security::getNavigationLabel(),
                    'url' => Security::getUrl(panel: 'member'),
                    'icon' => 'heroicon-o-shield-check',
                    'external' => true,
                ],
                [
                    'label' => YourData::getNavigationLabel(),
                    'url' => YourData::getUrl(panel: 'member'),
                    'icon' => 'heroicon-o-document-text',
                    'external' => true,
                ],
            ],
            'signOutUrl' => route('filament.member.auth.logout'),
        ]);
    }
}
