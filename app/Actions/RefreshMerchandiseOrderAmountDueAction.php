<?php

namespace App\Actions;

use App\Models\MerchandiseOrder;

class RefreshMerchandiseOrderAmountDueAction
{
    /**
     * @return array{order: MerchandiseOrder, amount_due_changed: bool}
     */
    public function __invoke(MerchandiseOrder $order): array
    {
        $order->loadMissing('lines');

        $previousDue = round((float) $order->amount_due, 2);
        $subtotal = $order->itemsSubtotal();
        $orderDiscount = min((float) $order->order_discount, $subtotal);
        $amountDue = max(0, round($subtotal - $orderDiscount, 2));

        $attributes = [
            'order_discount' => number_format($orderDiscount, 2, '.', ''),
            'amount_due' => number_format($amountDue, 2, '.', ''),
        ];

        if ($amountDue <= 0.0 && $order->paid_at === null) {
            $attributes['paid_at'] = now();
        }

        $order->update($attributes);

        return [
            'order' => $order->refresh()->load(['lines', 'user', 'team']),
            'amount_due_changed' => round($previousDue, 2) !== $amountDue,
        ];
    }
}
