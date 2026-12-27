<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\TeamFeature;
use App\Models\MerchandiseBackorder;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;

class MerchandiseBackorderPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManageBackorders($user, $this->currentTeam());
    }

    public function view(User $user, MerchandiseBackorder $merchandiseBackorder): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        $merchandiseBackorder->loadMissing('team');

        return $merchandiseBackorder->team instanceof Team
            && $this->canManageBackorders($user, $merchandiseBackorder->team);
    }

    public function create(User $user): bool
    {
        return $this->canManageBackorders($user, $this->currentTeam());
    }

    public function update(User $user, MerchandiseBackorder $merchandiseBackorder): bool
    {
        return $this->view($user, $merchandiseBackorder)
            && $merchandiseBackorder->isDraft();
    }

    public function delete(User $user, MerchandiseBackorder $merchandiseBackorder): bool
    {
        return $this->update($user, $merchandiseBackorder);
    }

    public function send(User $user, MerchandiseBackorder $merchandiseBackorder): bool
    {
        return $this->update($user, $merchandiseBackorder)
            && $merchandiseBackorder->lines()->exists();
    }

    public function recordGoodsIn(User $user, MerchandiseBackorder $merchandiseBackorder): bool
    {
        return $this->view($user, $merchandiseBackorder)
            && $merchandiseBackorder->isSent();
    }

    private function canManageBackorders(User $user, ?Team $team): bool
    {
        if ($user->isSuspended() || ! $team instanceof Team) {
            return false;
        }

        return $team->featureEnabled(TeamFeature::Shop)
            && $user->manages($team);
    }

    private function currentTeam(): ?Team
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team ? $tenant : null;
    }
}
