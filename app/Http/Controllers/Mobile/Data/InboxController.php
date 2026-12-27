<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Http\Controllers\Controller;
use App\Models\InboxNotification;
use App\Models\User;
use App\Support\Mobile\InboxPresenter;
use App\Support\PruneUnreachableInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function __invoke(Request $request): JsonResponse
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

        $unreadCount = $user->unreadNotifications()->count();
        $unreadLabel = $unreadCount > 0
            ? trans_choice(':count unread notification|:count unread notifications', $unreadCount, ['count' => $unreadCount])
            : null;

        return response()->json([
            'notifications' => (new InboxPresenter($user))->collection($notifications),
            'unread_count' => $unreadCount,
            'unread_label' => $unreadCount > 0
                ? __('Inbox').' ('.$unreadLabel.')'
                : null,
        ]);
    }
}
