<?php

namespace App\Tours\Manager;

use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Filament\Teams\Pages\ManagerDashboard;
use App\Filament\Teams\Resources\MerchandiseOrders\MerchandiseOrderResource;
use App\Filament\Teams\Resources\MerchandiseOrders\Pages\ListMerchandiseOrders;
use App\Filament\Teams\Resources\MerchandiseOrders\Pages\ViewMerchandiseOrder;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseAttention;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

class MerchandiseOrderReviewTour implements Tour
{
    public const KEY = 'manager.merchandise-order-review';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 83;
    }

    public function label(): string
    {
        return __('Review shop orders');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'orders',
            'review',
            'accept',
            'decline',
            'invoice',
            'merchandise',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ManagerDashboard::class,
            ListMerchandiseOrders::class,
            ViewMerchandiseOrder::class,
        ];
    }

    /**
     * Help “Open page” goes to Orders; the walkthrough can begin on Manager when the Shop strip is present.
     *
     * @return list<class-string>
     */
    public function entryPages(): array
    {
        return [
            ListMerchandiseOrders::class,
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

        return $this->pendingReviewOrders($tenant)->exists();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a shop order waiting for review.');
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

        $order = $this->pendingReviewOrders($tenant)->first();

        try {
            if ($order instanceof MerchandiseOrder) {
                return MerchandiseOrderResource::getUrl(
                    'view',
                    ['record' => $order],
                    panel: 'teams',
                    tenant: $tenant,
                );
            }

            return MerchandiseAttention::newOrdersUrl($tenant);
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Team && $this->pendingReviewOrders($tenant)->exists()) {
            return __('Open order');
        }

        return __('Open orders');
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
        $accept = __('Accept');
        $decline = __('Decline');

        $newOrders = __('New orders');

        return [
            TourStep::make(
                'teams.merchandise.shop-attention-new-orders',
                $newOrders,
                __('Open :new to filter Orders to what still needs review. Other shop work appears in this strip when it needs you.', [
                    'new' => '<strong>'.$newOrders.'</strong>',
                ]),
                'bottom',
            )->page(ManagerDashboard::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.shop-attention-new-orders',
                $newOrders,
                __('Open :new to filter this list to orders waiting for review — including other members, not only yours.', [
                    'new' => '<strong>'.$newOrders.'</strong>',
                ]),
                'bottom',
            )->page(ListMerchandiseOrders::class)
                // Pre-skipped when already filtered (Manager / recovery New orders URL).
                ->ensure(TourEnsure::OrdersReviewFiltersNeeded)
                ->allowPageInteraction()
                ->advanceOn('click')
                ->skipIfMissing(),
            TourStep::make(
                null,
                __('Review shop orders'),
                __('Members submit baskets for you to accept or decline before fulfilment starts.'),
            )->page(ListMerchandiseOrders::class),
            TourStep::make(
                'teams.merchandise.orders.list',
                __('Orders'),
                __('Submitted orders wait here. Open one that still needs review to continue.'),
                'bottom',
            )->page(ListMerchandiseOrders::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                null,
                __('Order'),
                __('Check the lines, discounts, and totals before you decide.'),
            )->page(ViewMerchandiseOrder::class),
            TourStep::make(
                'teams.merchandise.orders.issued-history',
                __('Issued history'),
                __('Open the member\'s past issues when deciding discounts — provided kit and replacements often sit there.'),
                'bottom',
            )->page(ViewMerchandiseOrder::class)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.orders.adjust-price',
                __('Adjust price'),
                __('Change a line’s price or enter a discount off list. Stop before saving if you are only exploring — it really updates the line.'),
                'left',
            )->page(ViewMerchandiseOrder::class)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::softModal(
                TourEnsure::MerchandiseAdjustPriceModalOpen,
                __('Adjust price'),
                __('Set the accepted unit price or the discount amount. Stop before saving — it really changes what the member owes on this line.'),
            )->page(ViewMerchandiseOrder::class),
            TourStep::make(
                'teams.merchandise.orders.order-discount',
                __('Order discount'),
                __('Take a value off the whole order when the credit does not belong to a single line. Stop before saving if you are only exploring.'),
                'bottom',
            )->page(ViewMerchandiseOrder::class)->ensure(TourEnsure::ModalClosed)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::softModal(
                TourEnsure::MerchandiseOrderDiscountModalOpen,
                __('Order discount'),
                __('Enter the order-level amount off. Stop before saving — it really updates the total due.'),
            )->page(ViewMerchandiseOrder::class),
            TourStep::make(
                'teams.merchandise.orders.amount-due',
                __('Total due'),
                __('This is what accepting will lock as amount due. When money is owed, that can ask the treasurer to arrange payment with the member.'),
                'bottom',
            )->page(ViewMerchandiseOrder::class)->ensure(TourEnsure::ModalClosed)->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.orders.accept',
                $accept,
                __('Open :accept when the order is fine. Stop before confirming if you are only exploring — it really accepts the order.', [
                    'accept' => '<strong>'.$accept.'</strong>',
                ]),
                'bottom',
            )->page(ViewMerchandiseOrder::class)->ensure(TourEnsure::ModalClosed)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::softModal(
                TourEnsure::MerchandiseAcceptModalOpen,
                __('Accept'),
                __('Add an optional note. Stop before confirming — :accept really moves the order on.', [
                    'accept' => '<strong>'.$accept.'</strong>',
                ]),
            )->page(ViewMerchandiseOrder::class),
            TourStep::make(
                'teams.merchandise.orders.decline',
                $decline,
                __('Use :decline when something needs to change. Stop before confirming if you are only exploring — it really declines the order.', [
                    'decline' => '<strong>'.$decline.'</strong>',
                ]),
                'bottom',
            )->page(ViewMerchandiseOrder::class)->ensure(TourEnsure::ModalClosed)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::softModal(
                TourEnsure::MerchandiseDeclineModalOpen,
                __('Decline'),
                __('Explain what needs to change. Stop before confirming — :decline really sends the order back.', [
                    'decline' => '<strong>'.$decline.'</strong>',
                ]),
            )->page(ViewMerchandiseOrder::class),
            TourStep::make(
                null,
                __('Done'),
                __('Accepted orders move on to supplier backorders and picking. Help can walk you through fulfilment when that work appears.'),
            )->page(ViewMerchandiseOrder::class)->ensure(TourEnsure::ModalClosed),
        ];
    }

    /**
     * @return Builder<MerchandiseOrder>
     */
    private function pendingReviewOrders(Team $team)
    {
        return MerchandiseOrder::query()
            ->forTeam($team)
            ->where('status', MerchandiseOrderStatus::Submitted)
            ->latest('submitted_at');
    }
}
