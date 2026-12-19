<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseOrder;

class RestoreMerchandiseOrderFromAmendingAction
{
    public function __invoke(MerchandiseOrder $order): MerchandiseOrder
    {
        if ($order->status !== MerchandiseOrderStatus::Amending) {
            return $order;
        }

        $prior = $order->amendingFromStatus() ?? MerchandiseOrderStatus::Submitted;

        $order->update([
            'status' => $prior,
            'amending_from' => null,
        ]);

        return $order->refresh();
    }
}
