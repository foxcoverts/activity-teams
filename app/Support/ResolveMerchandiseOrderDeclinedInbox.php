<?php

namespace App\Support;

use App\Models\InboxNotification;
use App\Models\MerchandiseOrder;
use App\Notifications\MerchandiseOrderDeclinedNotification;

final class ResolveMerchandiseOrderDeclinedInbox
{
    public function __invoke(MerchandiseOrder $order): void
    {
        InboxNotification::query()
            ->whereNull('read_at')
            ->where('type', MerchandiseOrderDeclinedNotification::class)
            ->where('data->subject_type', MerchandiseOrder::class)
            ->where('data->subject_id', $order->getKey())
            ->orderBy('id')
            ->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }
}
