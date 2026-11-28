<?php

namespace App\Actions;

use App\Models\MerchandiseBackorder;
use App\Models\MerchandiseOrderLine;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ToggleMerchandiseOrderLineArrivedAction
{
    public function __invoke(MerchandiseOrderLine $line, User $user, ?bool $arrived = null): MerchandiseOrderLine
    {
        $line->loadMissing(['backorder.team', 'variant']);

        $backorder = $line->backorder;

        if (! $backorder instanceof MerchandiseBackorder || ! $backorder->isSent()) {
            throw ValidationException::withMessages([
                'line' => __('Goods in is only available on sent backorders.'),
            ]);
        }

        if (! $user->can('recordGoodsIn', $backorder)) {
            throw ValidationException::withMessages([
                'line' => __('You cannot record goods in for this backorder.'),
            ]);
        }

        $shouldArrive = $arrived ?? ! $line->isArrived();

        if (! $shouldArrive && (int) $line->handed_over_quantity > 0) {
            throw ValidationException::withMessages([
                'line' => __('Goods in cannot be cleared after a handover.'),
            ]);
        }

        $line->update([
            'arrived_at' => $shouldArrive ? now() : null,
        ]);

        return $line->fresh() ?? $line;
    }
}
