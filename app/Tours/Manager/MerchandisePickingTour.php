<?php

namespace App\Tours\Manager;

use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Filament\Teams\Pages\MerchandisePicking;
use App\Models\MerchandiseOrderLine;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

class MerchandisePickingTour implements Tour
{
    public const KEY = 'manager.merchandise-picking';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 86;
    }

    public function label(): string
    {
        return __('Hand over orders');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'picking',
            'handover',
            'hand over',
            'collect',
            'merchandise',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MerchandisePicking::class,
        ];
    }

    public function autoStart(): bool
    {
        return true;
    }

    public function isOffered(User $user): bool
    {
        return $user->managedTeams()
            ->get()
            ->contains(fn (Team $team): bool => $team->featureEnabled(TeamFeature::Shop));
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Team
            || ! $user->manages($tenant)
            || ! $tenant->featureEnabled(TeamFeature::Shop)
        ) {
            return false;
        }

        return $this->readyToPick($tenant);
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs an accepted order with items ready to hand over.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        $tenant = $this->shopTeam($user);

        if (! $tenant instanceof Team) {
            return null;
        }

        try {
            return MerchandisePicking::getUrl(panel: 'teams', tenant: $tenant);
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open picking');
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * @return list<TourStep>
     */
    public function steps(): array
    {
        $handOver = __('Hand over');
        $issued = __('Issued');

        return [
            TourStep::make(
                null,
                __('Hand over orders'),
                __('Hand over arrived items or cupboard stock to the member who ordered them.'),
            ),
            TourStep::make(
                'teams.merchandise.picking.hand-over',
                $handOver,
                __('Open :hand_over for a line that is ready. Stop before confirming if you are only exploring — it really records the hand-over.', [
                    'hand_over' => '<strong>'.$handOver.'</strong>',
                ]),
                'left',
            )->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::softModal(
                TourEnsure::MerchandiseHandOverModalOpen,
                __('Hand over'),
                __('Confirm the quantity when asked. Stop before confirming if you are only exploring.'),
            ),
            TourStep::make(
                null,
                __('Done'),
                __('Issued history keeps a record of what left the cupboard — including gifts you record under :issued.', [
                    'issued' => '<strong>'.$issued.'</strong>',
                ]),
            )->ensure(TourEnsure::ModalClosed),
        ];
    }

    private function readyToPick(Team $team): bool
    {
        return $this->acceptedLines($team)->readyToHandOver()->exists();
    }

    /**
     * @return Builder<MerchandiseOrderLine>
     */
    private function acceptedLines(Team $team): Builder
    {
        return MerchandiseOrderLine::query()
            ->whereHas(
                'order',
                fn (Builder $orders): Builder => $orders
                    ->whereBelongsTo($team)
                    ->where('status', MerchandiseOrderStatus::Accepted),
            );
    }

    private function shopTeam(User $user): ?Team
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Team && $user->manages($tenant) && $tenant->featureEnabled(TeamFeature::Shop)) {
            return $tenant;
        }

        return $user->managedTeams()
            ->get()
            ->first(fn (Team $team): bool => $team->featureEnabled(TeamFeature::Shop));
    }
}
