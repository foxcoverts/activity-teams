<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ReorderMerchandiseOrderAction
{
    /**
     * @return array{requires_replace_confirm: bool}
     */
    public function __invoke(MerchandiseOrder $order, User $user, bool $replaceExisting = false): array
    {
        $order->loadMissing(['team', 'lines']);

        if ((string) $order->user_id !== (string) $user->getKey()) {
            throw ValidationException::withMessages([
                'order' => __('You can only reorder your own orders.'),
            ]);
        }

        if (! $user->can('reorder', $order) || ! $order->canBeReorderedByMember()) {
            throw ValidationException::withMessages([
                'order' => __('This order cannot be reordered.'),
            ]);
        }

        $team = $order->team;

        $hasBasket = MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->exists();

        if ($hasBasket && ! $replaceExisting) {
            return ['requires_replace_confirm' => true];
        }

        $existingPointer = MerchandiseBasketMeta::reopenOrderId($team, $user);

        if (filled($existingPointer)) {
            $other = MerchandiseOrder::query()->whereKey($existingPointer)->first();

            if ($other instanceof MerchandiseOrder && $other->status === MerchandiseOrderStatus::Amending) {
                resolve(RestoreMerchandiseOrderFromAmendingAction::class)($other);
            }
        }

        resolve(LoadMerchandiseOrderIntoBasketAction::class)(
            $order,
            $team,
            $user,
            setReopenPointer: false,
            replaceExisting: true,
        );

        return ['requires_replace_confirm' => false];
    }
}
