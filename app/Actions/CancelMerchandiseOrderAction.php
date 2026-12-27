<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\User;
use App\Support\ResolveMerchandiseOrderDeclinedInbox;
use App\Support\ResolveMerchandiseOrderSubmittedInbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelMerchandiseOrderAction
{
    public function __invoke(
        MerchandiseOrder $order,
        User $user,
        bool $allowManager = false,
        bool $force = false,
    ): MerchandiseOrder {
        $order->loadMissing('team');

        $isOwner = (string) $order->user_id === (string) $user->getKey();
        $isManager = $allowManager && $user->manages($order->team);

        if (! $force) {
            if ($isOwner && $order->canBeCancelledByMember()) {
                // ok
            } elseif ($isManager && $order->canBeCancelledByManager()) {
                // ok
            } else {
                throw ValidationException::withMessages([
                    'order' => __('This order can no longer be cancelled.'),
                ]);
            }
        } elseif (! $isOwner && ! $isManager) {
            throw ValidationException::withMessages([
                'order' => __('You cannot cancel this order.'),
            ]);
        }

        return DB::transaction(function () use ($order, $user, $isOwner): MerchandiseOrder {
            if ($order->status === MerchandiseOrderStatus::Amending && $isOwner) {
                resolve(ClearMerchandiseBasketAction::class)($order->team, $user, restoreAmendingOrder: false);
                MerchandiseBasketMeta::clearReopenOrder($order->team, $user);
            }

            $order->update([
                'status' => MerchandiseOrderStatus::Cancelled,
                'cancelled_at' => now(),
                'amending_from' => null,
            ]);

            $order = $order->refresh();

            resolve(ResolveMerchandiseOrderSubmittedInbox::class)($order);
            resolve(ResolveMerchandiseOrderDeclinedInbox::class)($order);

            return $order;
        });
    }
}
