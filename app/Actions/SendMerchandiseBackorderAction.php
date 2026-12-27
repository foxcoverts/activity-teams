<?php

namespace App\Actions;

use App\Models\MerchandiseBackorder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SendMerchandiseBackorderAction
{
    public function __invoke(MerchandiseBackorder $backorder, User $user): MerchandiseBackorder
    {
        $backorder->loadMissing(['team', 'supplier', 'lines']);

        if (! $user->can('send', $backorder)) {
            throw ValidationException::withMessages([
                'backorder' => __('You cannot send this backorder.'),
            ]);
        }

        if (! $backorder->isDraft()) {
            throw ValidationException::withMessages([
                'backorder' => __('This backorder has already been sent.'),
            ]);
        }

        if ($backorder->lines->isEmpty()) {
            throw ValidationException::withMessages([
                'backorder' => __('Add at least one line before sending.'),
            ]);
        }

        $wrongSupplier = $backorder->lines->contains(
            function ($line) use ($backorder): bool {
                $line->loadMissing('item');

                return $line->item?->merchandise_supplier_id !== $backorder->merchandise_supplier_id;
            },
        );

        if ($wrongSupplier) {
            throw ValidationException::withMessages([
                'backorder' => __('Every line must belong to this supplier.'),
            ]);
        }

        return DB::transaction(function () use ($backorder): MerchandiseBackorder {
            $backorder->update([
                'sent_at' => now(),
                'open_draft_key' => null,
            ]);

            return $backorder->fresh(['lines', 'supplier', 'team']) ?? $backorder;
        });
    }
}
