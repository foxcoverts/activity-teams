<?php

namespace App\Actions;

use App\Enums\MerchandiseHistorySource;
use App\Models\MerchandiseHistory;
use App\Models\MerchandiseItemVariant;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordMerchandiseGiftAction
{
    public function __invoke(
        Team $team,
        User $actor,
        User $member,
        MerchandiseItemVariant $variant,
        string $issuedOn,
        int $quantity,
        bool $fromCupboard,
        ?string $note = null,
    ): MerchandiseHistory {
        if (! $actor->can('create', MerchandiseHistory::class)) {
            throw ValidationException::withMessages([
                'gift' => __('You cannot record issued merchandise for this team.'),
            ]);
        }

        $variant->loadMissing('item');

        if ((string) $variant->item?->team_id !== (string) $team->getKey()) {
            throw ValidationException::withMessages([
                'merchandise_item_variant_id' => __('The selected variant does not belong to this team’s catalogue.'),
            ]);
        }

        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => __('Enter a quantity of at least 1.'),
            ]);
        }

        return DB::transaction(function () use ($team, $member, $variant, $issuedOn, $quantity, $fromCupboard, $note): MerchandiseHistory {
            if ($fromCupboard) {
                $locked = MerchandiseItemVariant::query()
                    ->whereKey($variant->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $locked instanceof MerchandiseItemVariant) {
                    throw ValidationException::withMessages([
                        'merchandise_item_variant_id' => __('This variant is no longer available.'),
                    ]);
                }

                if ($locked->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'quantity' => __('Only :count are on hand.', ['count' => $locked->stock_quantity]),
                    ]);
                }

                $locked->update([
                    'stock_quantity' => $locked->stock_quantity - $quantity,
                ]);
            }

            return MerchandiseHistory::query()->create([
                'team_id' => $team->getKey(),
                'user_id' => $member->getKey(),
                'merchandise_item_variant_id' => $variant->getKey(),
                'merchandise_order_line_id' => null,
                'quantity' => $quantity,
                'issued_on' => $issuedOn,
                'note' => filled($note) ? trim($note) : null,
                'source' => MerchandiseHistorySource::Gift,
            ]);
        });
    }
}
