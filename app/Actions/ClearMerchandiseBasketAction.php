<?php

namespace App\Actions;

use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Support\ResolveMerchandiseBasketStaleInbox;
use Illuminate\Support\Facades\DB;

class ClearMerchandiseBasketAction
{
    /**
     * Empty the basket and clear any reopen pointer, restoring an Amending order.
     */
    public function __invoke(Team $team, User $user, bool $restoreAmendingOrder = true): ?MerchandiseOrder
    {
        $restored = DB::transaction(function () use ($team, $user, $restoreAmendingOrder): ?MerchandiseOrder {
            $reopenId = MerchandiseBasketMeta::reopenOrderId($team, $user);
            $restored = null;

            MerchandiseBasketLine::query()
                ->forTeamUser($team, $user)
                ->delete();

            MerchandiseBasketMeta::query()
                ->where('team_id', $team->getKey())
                ->where('user_id', $user->getKey())
                ->update([
                    'reopen_merchandise_order_id' => null,
                    'basket_nudged_at' => null,
                ]);

            if ($restoreAmendingOrder && filled($reopenId)) {
                $order = MerchandiseOrder::query()
                    ->whereKey($reopenId)
                    ->where('team_id', $team->getKey())
                    ->where('user_id', $user->getKey())
                    ->first();

                if ($order instanceof MerchandiseOrder) {
                    $restored = resolve(RestoreMerchandiseOrderFromAmendingAction::class)($order);
                }
            }

            return $restored;
        });

        resolve(ResolveMerchandiseBasketStaleInbox::class)($team, $user);

        return $restored;
    }
}
