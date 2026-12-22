<?php

namespace App\Actions;

use App\Enums\MerchandiseHistorySource;
use App\Models\MerchandiseHistory;
use App\Models\MerchandiseItemVariant;
use App\Models\MerchandiseOrderLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HandOverMerchandiseOrderLineAction
{
    public function __invoke(MerchandiseOrderLine $line, User $user, int $quantity): MerchandiseOrderLine
    {
        $line->loadMissing(['order.team', 'order.user', 'variant']);

        if (! $user->can('handOver', $line->order)) {
            throw ValidationException::withMessages([
                'line' => __('You cannot hand over items on this order.'),
            ]);
        }

        if (! $line->isReadyToHandOver()) {
            throw ValidationException::withMessages([
                'line' => __('This line is not ready to hand over.'),
            ]);
        }

        $outstanding = $line->outstandingQuantity();

        if ($quantity < 1 || $quantity > $outstanding) {
            throw ValidationException::withMessages([
                'quantity' => __('Enter a quantity between 1 and :max.', ['max' => $outstanding]),
            ]);
        }

        $fromCupboard = $line->isCupboardHandoverPath();

        return DB::transaction(function () use ($line, $quantity, $fromCupboard): MerchandiseOrderLine {
            $variant = null;

            if ($fromCupboard) {
                $variant = MerchandiseItemVariant::query()
                    ->whereKey($line->merchandise_item_variant_id)
                    ->lockForUpdate()
                    ->first();

                if (! $variant instanceof MerchandiseItemVariant) {
                    throw ValidationException::withMessages([
                        'line' => __('This variant is no longer available.'),
                    ]);
                }

                if ($variant->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'quantity' => __('Only :count are on hand.', ['count' => $variant->stock_quantity]),
                    ]);
                }

                $variant->update([
                    'stock_quantity' => $variant->stock_quantity - $quantity,
                ]);
            }

            $line->update([
                'handed_over_quantity' => $line->handed_over_quantity + $quantity,
            ]);

            MerchandiseHistory::query()->create([
                'team_id' => $line->order->team_id,
                'user_id' => $line->order->user_id,
                'merchandise_item_variant_id' => $line->merchandise_item_variant_id,
                'merchandise_order_line_id' => $line->getKey(),
                'quantity' => $quantity,
                'issued_on' => now()->toDateString(),
                'note' => null,
                'source' => MerchandiseHistorySource::OrderHandover,
            ]);

            return $line->fresh(['order', 'variant']) ?? $line;
        });
    }
}
