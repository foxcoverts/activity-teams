<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseOrderLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveMerchandiseOrderLineAction
{
    /**
     * @return array{amount_due_changed: bool, order_cancelled: bool}
     */
    public function __invoke(MerchandiseOrderLine $line, User $user): array
    {
        $line->loadMissing(['order.team', 'order.lines']);
        $order = $line->order;

        if (! $user->can('amendLine', $order)) {
            throw ValidationException::withMessages([
                'line' => __('You cannot remove this order line.'),
            ]);
        }

        if (! $line->canBeAmended()) {
            throw ValidationException::withMessages([
                'line' => __('This line can no longer be changed.'),
            ]);
        }

        $isManager = $user->manages($order->team);
        $isOwner = (string) $order->user_id === (string) $user->getKey();

        if ($isOwner && ! $isManager) {
            if ($order->status !== MerchandiseOrderStatus::Accepted || $order->isPaid()) {
                throw ValidationException::withMessages([
                    'line' => __('Reopen this order to make that change.'),
                ]);
            }
        } elseif (! in_array($order->status, [
            MerchandiseOrderStatus::Submitted,
            MerchandiseOrderStatus::Accepted,
        ], true)) {
            throw ValidationException::withMessages([
                'line' => __('This order cannot be edited right now.'),
            ]);
        }

        return DB::transaction(function () use ($line, $order, $user): array {
            $line->delete();
            $order->refresh()->load('lines');

            if ($order->lines->isEmpty()) {
                resolve(CancelMerchandiseOrderAction::class)(
                    $order,
                    $user,
                    allowManager: $user->manages($order->team),
                    force: true,
                );

                return [
                    'amount_due_changed' => true,
                    'order_cancelled' => true,
                ];
            }

            $amountDueChanged = false;

            if ($order->status === MerchandiseOrderStatus::Accepted) {
                $refresh = resolve(RefreshMerchandiseOrderAmountDueAction::class)($order);
                $amountDueChanged = $refresh['amount_due_changed'];
            }

            return [
                'amount_due_changed' => $amountDueChanged,
                'order_cancelled' => false,
            ];
        });
    }
}
