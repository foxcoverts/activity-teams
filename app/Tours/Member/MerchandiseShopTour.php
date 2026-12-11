<?php

namespace App\Tours\Member;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\MerchandiseBasketLines\Pages\ListMerchandiseBasketLines;
use App\Filament\Teams\Resources\MerchandiseShops\MerchandiseShopResource;
use App\Filament\Teams\Resources\MerchandiseShops\Pages\ListMerchandiseShops;
use App\Filament\Teams\Resources\MerchandiseShops\Pages\ViewMerchandiseShop;
use App\Models\MerchandiseItem;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class MerchandiseShopTour implements Tour
{
    public const KEY = 'member.merchandise-shop';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 81;
    }

    public function label(): string
    {
        return __('Shop');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'shop',
            'basket',
            'cart',
            'order',
            'stash',
            'merchandise',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ListMerchandiseShops::class,
            ViewMerchandiseShop::class,
            ListMerchandiseBasketLines::class,
        ];
    }

    public function autoStart(): bool
    {
        return true;
    }

    public function isOffered(User $user): bool
    {
        return $user->teams()
            ->whereFeatureIsEnabled(TeamFeature::Shop)
            ->exists();
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Team
            || ! $tenant->featureEnabled(TeamFeature::Shop)
            || ! $user->isCurrentMemberOf($tenant)
        ) {
            return false;
        }

        return MerchandiseItem::query()
            ->whereBelongsTo($tenant)
            ->available()
            ->exists();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs something for sale in the shop.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Team || ! $tenant->featureEnabled(TeamFeature::Shop)) {
            $tenant = $user->teams()
                ->whereFeatureIsEnabled(TeamFeature::Shop)
                ->first();
        }

        if (! $tenant instanceof Team) {
            return null;
        }

        try {
            return MerchandiseShopResource::getUrl(panel: 'teams', tenant: $tenant);
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open shop');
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
        $add = __('Add to basket');
        $submit = __('Submit order');
        $orders = __('Orders');

        $user = auth()->user();
        $tenant = Filament::getTenant();
        $managesShop = $user instanceof User
            && $tenant instanceof Team
            && $user->manages($tenant);

        $done = __('Track progress under :orders.', [
            'orders' => '<strong>'.$orders.'</strong>',
        ]);

        if ($managesShop) {
            $done .= ' '.__('Help can walk you through reviewing and fulfilling shop orders as a manager.');
        }

        return [
            TourStep::make(
                null,
                __('Shop'),
                __('Browse this team’s merchandise. Open a product to choose options and add it to your basket.'),
            )->page(ListMerchandiseShops::class),
            TourStep::make(
                'teams.shop.product',
                __('A product'),
                __('Open a product to see options, personalisation, and price.'),
                'bottom',
            )->page(ListMerchandiseShops::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                null,
                __('Product'),
                __('Check the details, then pick options if the item has more than one.'),
            )->page(ViewMerchandiseShop::class),
            TourStep::make(
                'teams.shop.options',
                __('Options'),
                __('Choose size, colour, or other options when the product offers them.'),
                'left',
            )->page(ViewMerchandiseShop::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.shop.personalisation',
                __('Personalisation'),
                __('Some items ask for name, initials, or similar details before you add them.'),
                'left',
            )->page(ViewMerchandiseShop::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.shop.add-to-basket',
                $add,
                __('Use :add to put this product in your basket. You can change quantities or remove it before you submit.', [
                    'add' => '<strong>'.$add.'</strong>',
                ]),
                'top',
            )->page(ViewMerchandiseShop::class)->allowPageInteraction()->advanceOn('click'),
            TourStep::navbarShortcut(
                'teams.shop.basket-icon',
                __('Basket'),
                __('Open :basket from the cart shortcut in the header to review what you have added.', [
                    'basket' => '<strong>'.__('Basket').'</strong>',
                ]),
            )->page(ViewMerchandiseShop::class),
            TourStep::make(
                'teams.shop.basket-lines',
                __('Your lines'),
                __('Change quantities or remove lines before you submit.'),
                'bottom',
            )->page(ListMerchandiseBasketLines::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.shop.submit-order',
                $submit,
                __('Press :submit when the basket is ready. Stop before confirming if you are only exploring — it really sends the order for review.', [
                    'submit' => '<strong>'.$submit.'</strong>',
                ]),
                'top',
            )->page(ListMerchandiseBasketLines::class)->allowPageInteraction(),
            TourStep::make(
                'teams.shop.remove-all',
                __('Remove all items'),
                __('If you were only exploring, open :remove to clear the basket before you leave.', [
                    'remove' => '<strong>'.__('Remove all items').'</strong>',
                ]),
                'top',
            )->page(ListMerchandiseBasketLines::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::softModal(
                TourEnsure::ShopRemoveAllModalOpen,
                __('Clear the basket?'),
                __('Stop before :confirm if you still want these lines — it really empties the basket.', [
                    'confirm' => '<strong>'.__('Remove all').'</strong>',
                ]),
            )->page(ListMerchandiseBasketLines::class),
            TourStep::make(
                null,
                __('Done'),
                $done,
            )->page(ListMerchandiseBasketLines::class)->ensure(TourEnsure::ModalClosed),
        ];
    }
}
