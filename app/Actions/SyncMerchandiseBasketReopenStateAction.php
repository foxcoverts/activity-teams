<?php

namespace App\Actions;

use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;

class SyncMerchandiseBasketReopenStateAction
{
    /**
     * If the basket is empty but a reopen pointer remains, restore the order and clear the pointer.
     */
    public function __invoke(Team $team, User $user): ?MerchandiseOrder
    {
        $hasLines = MerchandiseBasketLine::query()
            ->forTeamUser($team, $user)
            ->exists();

        if ($hasLines) {
            return null;
        }

        $reopenId = MerchandiseBasketMeta::reopenOrderId($team, $user);

        if (blank($reopenId)) {
            return null;
        }

        return resolve(ClearMerchandiseBasketAction::class)($team, $user, restoreAmendingOrder: true);
    }
}
