<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;

class MerchandiseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        $team = $this->currentTeam();

        return $team instanceof Team
            && $team->featureEnabled(TeamFeature::Shop)
            && $user->isCurrentMemberOf($team);
    }

    public function view(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        $merchandiseOrder->loadMissing('team');
        $team = $merchandiseOrder->team;

        if (! $team instanceof Team || ! $team->featureEnabled(TeamFeature::Shop)) {
            return false;
        }

        if ($user->manages($team)) {
            return true;
        }

        return $user->isCurrentMemberOf($team)
            && (string) $merchandiseOrder->user_id === (string) $user->getKey();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return false;
    }

    public function delete(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return false;
    }

    public function cancel(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        if (! $this->view($user, $merchandiseOrder)) {
            return false;
        }

        $merchandiseOrder->loadMissing('team');

        if ((string) $merchandiseOrder->user_id === (string) $user->getKey()
            && $merchandiseOrder->canBeCancelledByMember()
        ) {
            return true;
        }

        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->canBeCancelledByManager();
    }

    public function reopen(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->view($user, $merchandiseOrder)
            && (string) $merchandiseOrder->user_id === (string) $user->getKey()
            && $merchandiseOrder->canBeReopenedByMember();
    }

    public function restoreForReview(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->canBeRestoredForReviewByManager();
    }

    public function reorder(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->view($user, $merchandiseOrder)
            && (string) $merchandiseOrder->user_id === (string) $user->getKey()
            && $merchandiseOrder->canBeReorderedByMember();
    }

    public function amendLine(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        if (! $this->view($user, $merchandiseOrder)) {
            return false;
        }

        $merchandiseOrder->loadMissing('team');

        if ($merchandiseOrder->status === MerchandiseOrderStatus::Amending) {
            return false;
        }

        if ($this->managesOrderTeam($user, $merchandiseOrder)
            && in_array($merchandiseOrder->status, [
                MerchandiseOrderStatus::Submitted,
                MerchandiseOrderStatus::Approved,
            ], true)
        ) {
            return true;
        }

        return (string) $merchandiseOrder->user_id === (string) $user->getKey()
            && $merchandiseOrder->status === MerchandiseOrderStatus::Approved
            && ! $merchandiseOrder->isPaid();
    }

    public function discount(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->canBeReviewed();
    }

    public function approve(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->canBeReviewed();
    }

    public function reject(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->canBeReviewed();
    }

    public function handOver(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->status === MerchandiseOrderStatus::Approved;
    }

    public function markPaid(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->isUnpaid();
    }

    public function requestTreasurerInvoice(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        return $this->managesOrderTeam($user, $merchandiseOrder)
            && $merchandiseOrder->isUnpaid();
    }

    private function managesOrderTeam(User $user, MerchandiseOrder $merchandiseOrder): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        $merchandiseOrder->loadMissing('team');
        $team = $merchandiseOrder->team;

        return $team instanceof Team
            && $team->featureEnabled(TeamFeature::Shop)
            && $user->manages($team);
    }

    private function currentTeam(): ?Team
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team ? $tenant : null;
    }
}
