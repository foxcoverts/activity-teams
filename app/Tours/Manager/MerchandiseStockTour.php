<?php

namespace App\Tours\Manager;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\MerchandiseItems\MerchandiseItemResource;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\EditMerchandiseItem;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\ListMerchandiseItems;
use App\Models\MerchandiseItem;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

class MerchandiseStockTour implements Tour
{
    public const KEY = 'manager.merchandise-stock';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 87;
    }

    public function label(): string
    {
        return __('Merchandise stock');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'stock',
            'quantity',
            'inventory',
            'merchandise',
        ];
    }

    /**
     * Edit first so Help Open / Start land on Stock. List stays for Help on Items.
     *
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            EditMerchandiseItem::class,
            ListMerchandiseItems::class,
        ];
    }

    /**
     * @return list<class-string>
     */
    public function entryPages(): array
    {
        return [
            EditMerchandiseItem::class,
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

        return $this->catalogueItems($tenant)->exists();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a merchandise item to adjust stock.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Team || ! $user->manages($tenant) || ! $tenant->featureEnabled(TeamFeature::Shop)) {
            $tenant = $user->managedTeams()
                ->get()
                ->first(fn (Team $team): bool => $team->featureEnabled(TeamFeature::Shop));
        }

        if (! $tenant instanceof Team) {
            return null;
        }

        $item = $this->catalogueItems($tenant)->first();

        try {
            if ($item instanceof MerchandiseItem) {
                return MerchandiseItemResource::getUrl(
                    'edit',
                    ['record' => $item],
                    panel: 'teams',
                    tenant: $tenant,
                );
            }

            return MerchandiseItemResource::getUrl(panel: 'teams', tenant: $tenant);
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Team && $this->catalogueItems($tenant)->exists()) {
            return __('Open stock');
        }

        return __('Open items');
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
        $edit = __('Edit');
        $stock = __('Stock');

        return [
            TourStep::make(
                null,
                __('Merchandise stock'),
                __('Cupboard on-hand counts live on each product after it exists. Picking and goods-in change them in day-to-day work.'),
            )->page(ListMerchandiseItems::class),
            TourStep::make(
                'teams.merchandise.items.edit',
                $edit,
                __('Open :edit on a product, then use the Stock tab.', [
                    'edit' => '<strong>'.$edit.'</strong>',
                ]),
                'left',
            )->page(ListMerchandiseItems::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.items.tab-stock',
                $stock,
                __('Open :stock for on-hand counts per variant. New variants start at 0.', [
                    'stock' => '<strong>'.$stock.'</strong>',
                ]),
                'bottom',
            )->page(EditMerchandiseItem::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.items.stock',
                $stock,
                __('Adjust quantities for sofa finds, returns, and other corrections outside picking and goods-in. Stop before saving if you are only exploring.'),
                'bottom',
            )->page(EditMerchandiseItem::class)->ensure(TourEnsure::MerchandiseItemStockTab)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                null,
                __('Done'),
                __('Save when the counts are right. Help covers reviewing orders and fulfilment when members start buying.'),
            )->page(EditMerchandiseItem::class),
        ];
    }

    /**
     * @return Builder<MerchandiseItem>
     */
    private function catalogueItems(Team $team)
    {
        return MerchandiseItem::query()
            ->forTeam($team)
            ->orderBy('title');
    }
}
