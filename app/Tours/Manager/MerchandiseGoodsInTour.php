<?php

namespace App\Tours\Manager;

use App\Enums\TeamFeature;
use App\Filament\Teams\Pages\MerchandiseGoodsIn;
use App\Filament\Teams\Resources\MerchandiseBackorders\Pages\ViewMerchandiseBackorder;
use App\Models\MerchandiseBackorder;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

class MerchandiseGoodsInTour implements Tour
{
    public const KEY = 'manager.merchandise-goods-in';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 85;
    }

    public function label(): string
    {
        return __('Goods-in');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'goods in',
            'goods-in',
            'delivery',
            'arrived',
            'merchandise',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MerchandiseGoodsIn::class,
            ViewMerchandiseBackorder::class,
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

        return $this->awaitingArrival($tenant)->exists();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a sent supplier order with lines still awaiting arrival.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        $tenant = $this->shopTeam($user);

        if (! $tenant instanceof Team) {
            return null;
        }

        try {
            return MerchandiseGoodsIn::getUrl(panel: 'teams', tenant: $tenant);
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open goods-in');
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
        $markAll = __('Mark all arrived');
        $clear = __('Clear arrived');

        return [
            TourStep::make(
                null,
                __('Goods-in'),
                __('After a supplier order is sent, mark arrivals here so picking can hand them over.'),
            )->page(MerchandiseGoodsIn::class),
            TourStep::make(
                'teams.merchandise.goods-in',
                __('Awaiting arrival'),
                __('Open a sent order to mark its lines arrived.'),
                'bottom',
            )->page(MerchandiseGoodsIn::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.goods-in.arrived',
                __('Arrived'),
                __('Tick a line when it arrives from the supplier. It saves straight away and readies the item for Picking — untick it if you are only exploring.'),
                'right',
            )->page(ViewMerchandiseBackorder::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.goods-in.mark-all',
                $markAll,
                __('When the whole delivery is in, :mark ticks every line at once. It saves straight away too — :clear undoes it.', [
                    'mark' => '<strong>'.$markAll.'</strong>',
                    'clear' => '<strong>'.$clear.'</strong>',
                ]),
                'top',
            )->page(ViewMerchandiseBackorder::class)->skipIfMissing(),
            TourStep::make(
                null,
                __('Done'),
                __('Arrived lines move to Picking. Cupboard corrections without a supplier order live on the Stock tab.'),
            )->page(ViewMerchandiseBackorder::class),
        ];
    }

    /**
     * @return Builder<MerchandiseBackorder>
     */
    private function awaitingArrival(Team $team): Builder
    {
        return MerchandiseBackorder::query()
            ->whereBelongsTo($team)
            ->sent()
            ->whereHas(
                'lines',
                fn (Builder $lines): Builder => $lines
                    ->whereNull('arrived_at')
                    ->whereColumn('handed_over_quantity', '<', 'quantity'),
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
