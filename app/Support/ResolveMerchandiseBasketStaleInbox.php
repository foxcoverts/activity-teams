<?php

namespace App\Support;

use App\Models\InboxNotification;
use App\Models\MerchandiseBasketMeta;
use App\Models\Team;
use App\Models\User;
use App\Notifications\MerchandiseBasketStaleNotification;

final class ResolveMerchandiseBasketStaleInbox
{
    public function __invoke(Team $team, User $user): void
    {
        $meta = MerchandiseBasketMeta::query()
            ->where('team_id', $team->getKey())
            ->where('user_id', $user->getKey())
            ->first();

        if (! $meta instanceof MerchandiseBasketMeta) {
            return;
        }

        InboxNotification::query()
            ->whereNull('read_at')
            ->where('type', MerchandiseBasketStaleNotification::class)
            ->where('data->subject_type', MerchandiseBasketMeta::class)
            ->where('data->subject_id', $meta->getKey())
            ->orderBy('id')
            ->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }
}
