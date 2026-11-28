<?php

namespace App\Support;

use App\Models\InboxNotification;
use App\Models\MerchandiseOrder;
use App\Notifications\MerchandiseOrderRejectedNotification;

final class ResolveMerchandiseOrderRejectedInbox
{
    public function __invoke(MerchandiseOrder $order): void
    {
        InboxNotification::query()
            ->whereNull('read_at')
            ->where('type', MerchandiseOrderRejectedNotification::class)
            ->where('data->subject_type', MerchandiseOrder::class)
            ->where('data->subject_id', $order->getKey())
            ->orderBy('id')
            ->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }
}
