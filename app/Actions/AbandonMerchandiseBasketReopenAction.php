<?php

namespace App\Actions;

use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;

class AbandonMerchandiseBasketReopenAction
{
    /**
     * Cancel reopen: empty basket, clear pointer, restore prior status.
     */
    public function __invoke(Team $team, User $user): ?MerchandiseOrder
    {
        return resolve(ClearMerchandiseBasketAction::class)($team, $user, restoreAmendingOrder: true);
    }
}
