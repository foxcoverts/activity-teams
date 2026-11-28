<?php

namespace App\Actions;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReopenMerchandiseOrderAction
{
    /**
     * @return array{order: MerchandiseOrder, requires_replace_confirm: bool}
     */
    public function __invoke(MerchandiseOrder $order, User $user, bool $replaceExisting = false): array
    {
        $order->loadMissing(['team', 'lines']);

        if ((string) $order->user_id !== (string) $user->getKey()) {
            throw ValidationException::withMessages([
                'order' => __('You can only reopen your own orders.'),
            ]);
        }

        if (! $user->can('reopen', $order) || ! $order->canBeReopenedByMember()) {
            throw ValidationException::withMessages([
                'order' => __('This order cannot be reopened.'),
            ]);
        }

        $team = $order->team;

        $existingPointer = MerchandiseBasketMeta::reopenOrderId($team, $user);
        $hasBasket = MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->exists();

        if ($hasBasket && ! $replaceExisting) {
            return [
                'order' => $order,
                'requires_replace_confirm' => true,
            ];
        }

        if (filled($existingPointer) && (string) $existingPointer !== (string) $order->getKey()) {
            $other = MerchandiseOrder::query()->whereKey($existingPointer)->first();

            if ($other instanceof MerchandiseOrder && $other->status === MerchandiseOrderStatus::Amending) {
                app(RestoreMerchandiseOrderFromAmendingAction::class)($other);
            }
        }

        $order = DB::transaction(function () use ($order, $user, $team): MerchandiseOrder {
            $prior = $order->status;

            $order->update([
                'status' => MerchandiseOrderStatus::Amending,
                'amending_from' => $prior->value,
            ]);

            app(LoadMerchandiseOrderIntoBasketAction::class)(
                $order->refresh()->load('lines'),
                $team,
                $user,
                setReopenPointer: true,
                replaceExisting: true,
            );

            return $order->refresh();
        });

        return [
            'order' => $order,
            'requires_replace_confirm' => false,
        ];
    }
}
