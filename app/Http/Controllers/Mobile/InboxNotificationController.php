<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\InboxNotification;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\StickyFullSite;
use App\Support\PruneUnreachableInbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InboxNotificationController extends Controller
{
    public function __invoke(Request $request, InboxNotification $notification): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->ensureOwner($user, $notification);

        if (PruneUnreachableInbox::prune(collect([$notification]))->isEmpty()) {
            return redirect()
                ->route('mobile.inbox')
                ->with('status', __('No longer available'));
        }

        $notification->refresh();
        $notification->markReadForDelivery();

        $original = $notification->destinationUrl();
        $destination = MobileUrl::preferMobile($original);

        if ($destination === null) {
            return redirect()
                ->route('mobile.inbox')
                ->with('status', __('No longer available'));
        }

        if (! MobileUrl::isMobileDestination($original)) {
            StickyFullSite::enable();
        }

        return redirect()->to($destination);
    }

    private function ensureOwner(User $user, InboxNotification $notification): void
    {
        abort_unless(
            $notification->notifiable_id === $user->getKey()
                && $notification->notifiable_type === $user->getMorphClass(),
            404,
        );
    }
}
