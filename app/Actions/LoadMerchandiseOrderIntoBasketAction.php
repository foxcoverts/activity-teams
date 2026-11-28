<?php

namespace App\Actions;

use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoadMerchandiseOrderIntoBasketAction
{
    /**
     * Replace the member's basket with a copy of the order lines.
     *
     * @return array{replaced: bool}
     */
    public function __invoke(
        MerchandiseOrder $order,
        Team $team,
        User $user,
        bool $setReopenPointer,
        bool $replaceExisting = false,
    ): array {
        if ((string) $order->team_id !== (string) $team->getKey()
            || (string) $order->user_id !== (string) $user->getKey()
        ) {
            throw ValidationException::withMessages([
                'order' => __('You can only load your own orders into the basket.'),
            ]);
        }

        $order->loadMissing('lines.item', 'lines.variant');

        $hadLines = MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->exists();

        if ($hadLines && ! $replaceExisting) {
            throw ValidationException::withMessages([
                'basket' => __('Your basket already has items. Confirm to replace them.'),
            ]);
        }

        DB::transaction(function () use ($order, $team, $user, $setReopenPointer): void {
            MerchandiseBasketLine::query()
                ->forTeamUser($team, $user)
                ->delete();

            foreach ($order->lines as $index => $line) {
                MerchandiseBasketLine::query()->create([
                    'team_id' => $team->getKey(),
                    'user_id' => $user->getKey(),
                    'merchandise_item_id' => $line->merchandise_item_id,
                    'merchandise_item_variant_id' => $line->merchandise_item_variant_id,
                    'item_title' => $line->item_title,
                    'variant_label' => $line->variant_label,
                    'quantity' => $line->quantity,
                    'personalisation' => $line->personalisation,
                ]);
            }

            if ($setReopenPointer) {
                MerchandiseBasketMeta::setReopenOrder($team, $user, $order);
            } else {
                MerchandiseBasketMeta::clearReopenOrder($team, $user);
            }
        });

        return ['replaced' => $hadLines];
    }
}
