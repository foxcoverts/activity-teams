<?php

namespace App\Http\Controllers\Mobile;

use App\Filament\Member\Pages\NotificationSettings;
use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Http\Controllers\Controller;
use App\Models\InboxNotification;
use App\Models\User;
use App\Support\Mobile\InboxPresenter;
use App\Support\Mobile\MobileUrl;
use App\Support\PruneUnreachableInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        PruneUnreachableInbox::forUser($user);

        $notifications = InboxNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->latest()
            ->limit(50)
            ->get();

        return view('mobile.inbox', [
            'title' => __('Inbox'),
            'tab' => 'inbox',
            'notifications' => $notifications,
            'rows' => (new InboxPresenter($user))->collection($notifications),
            'filamentUrl' => MobileUrl::fullSite(InboxResource::getUrl(panel: 'member')),
            'headerAction' => [
                'url' => NotificationSettings::getUrl(panel: 'member'),
                'label' => __('Notification settings'),
                'icon' => 'heroicon-o-cog-6-tooth',
                'external' => true,
            ],
        ]);
    }
}
