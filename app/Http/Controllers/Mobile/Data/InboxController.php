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

        return response()->json([
            'notifications' => (new InboxPresenter($user))->collection($notifications),
        ]);
    }
}
