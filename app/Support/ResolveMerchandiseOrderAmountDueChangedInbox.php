<?php

namespace App\Support;

use App\Models\InboxNotification;
use App\Models\MerchandiseOrder;
use App\Notifications\MerchandiseOrderAmountDueChangedNotification;

final class ResolveMerchandiseOrderAmountDueChangedInbox
{
    public function __invoke(MerchandiseOrder $order): void
    {
        InboxNotification::query()
            ->whereNull('read_at')
            ->where('type', MerchandiseOrderAmountDueChangedNotification::class)
            ->where('data->subject_type', MerchandiseOrder::class)
            ->where('data->subject_id', $order->getKey())
            ->orderBy('id')
            ->each(fn (InboxNotification $notification) => $notification->markReadForDelivery());
    }
}
