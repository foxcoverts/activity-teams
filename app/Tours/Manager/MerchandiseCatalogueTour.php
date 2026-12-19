<?php

namespace App\Tours\Manager;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\MerchandiseItems\MerchandiseItemResource;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\CreateMerchandiseItem;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\ListMerchandiseItems;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class MerchandiseCatalogueTour implements Tour
{
    public const KEY = 'manager.merchandise-catalogue';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 82;
    }

    public function label(): string
    {
        return __('Merchandise items');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'catalogue',
            'catalog',
            'items',
            'stock',
            'merchandise',
            'variants',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ListMerchandiseItems::class,
            CreateMerchandiseItem::class,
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

        return $tenant instanceof Team
            && $user->manages($tenant)
            && $tenant->featureEnabled(TeamFeature::Shop);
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

        try {
            return MerchandiseItemResource::getUrl('create', panel: 'teams', tenant: $tenant);
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('New item');
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * Soft create: explore multi-axis variants and personalisation without saving.
     *
     * @return list<TourStep>
     */
    public function steps(): array
    {
        $newItem = __('New item');
        $variants = __('Variants');
        $personalisation = __('Personalisation');
        $create = __('Create');

        return [
            TourStep::make(
                null,
                __('Merchandise items'),
                __('Products need more than a title — sizes and colours as variants, and optional personalisation for the shop form.'),
            )->page(ListMerchandiseItems::class),
            TourStep::make(
                'teams.merchandise.items.new',
                $newItem,
                __('Open :new to try a soft create. Stop before saving if you are only exploring.', [
                    'new' => '<strong>'.$newItem.'</strong>',
                ]),
                'bottom',
            )->page(ListMerchandiseItems::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'teams.merchandise.items.form',
                __('Details'),
                __('Add a title and set availability when you are ready to sell. Variants and personalisation are on their own tabs.'),
                'bottom',
            )->page(CreateMerchandiseItem::class)->allowPageInteraction(),
            TourStep::make(
                'teams.merchandise.items.tab-variants',
                $variants,
                __('Open :variants to set option axes and SKUs.', [
                    'variants' => '<strong>'.$variants.'</strong>',
                ]),
                'bottom',
            )->page(CreateMerchandiseItem::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.items.variants',
                $variants,
                __('For a multi-axis item, add axes such as Size and Colour with their values, then use Add missing to build the SKU grid and Set price across matching combinations. A simple product can stay as a single labelled variant.'),
                'bottom',
            )->page(CreateMerchandiseItem::class)->ensure(TourEnsure::MerchandiseItemVariantsTab)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.items.tab-personalisation',
                $personalisation,
                __('Open :personalisation for optional fields members fill when ordering.', [
                    'personalisation' => '<strong>'.$personalisation.'</strong>',
                ]),
                'bottom',
            )->page(CreateMerchandiseItem::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.items.personalisation',
                $personalisation,
                __('Add a field such as name on a shirt. It can be required and may carry a per-item surcharge. Skip this tab when the product needs none.'),
                'bottom',
            )->page(CreateMerchandiseItem::class)->ensure(TourEnsure::MerchandiseItemPersonalisationTab)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.items.create',
                $create,
                __('Press :create only when you mean to save. Stop here if you were only exploring — leave without saving.', [
                    'create' => '<strong>'.$create.'</strong>',
                ]),
                'top',
            )->page(CreateMerchandiseItem::class)->allowPageInteraction(),
            TourStep::make(
                null,
                __('Done'),
                __('Cupboard stock lives on the Stock tab after the item exists — Help can walk you through that when you have something to stock. Review and fulfilment tours cover what happens after members order.'),
            )->page(CreateMerchandiseItem::class),
        ];
    }
}
