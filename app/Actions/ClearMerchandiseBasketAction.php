<?php

namespace App\Actions;

use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ClearMerchandiseBasketAction
{
    /**
     * Empty the basket and clear any reopen pointer, restoring an Amending order.
     */
    public function __invoke(Team $team, User $user, bool $restoreAmendingOrder = true): ?MerchandiseOrder
    {
        return DB::transaction(function () use ($team, $user, $restoreAmendingOrder): ?MerchandiseOrder {
            $reopenId = MerchandiseBasketMeta::reopenOrderId($team, $user);
            $restored = null;

            MerchandiseBasketLine::query()
                ->forTeamUser($team, $user)
                ->delete();

            MerchandiseBasketMeta::clearReopenOrder($team, $user);

            if ($restoreAmendingOrder && filled($reopenId)) {
                $order = MerchandiseOrder::query()
                    ->whereKey($reopenId)
                    ->where('team_id', $team->getKey())
                    ->where('user_id', $user->getKey())
                    ->first();

                if ($order instanceof MerchandiseOrder) {
                    $restored = app(RestoreMerchandiseOrderFromAmendingAction::class)($order);
                }
            }

            return $restored;
        });
    }
}
