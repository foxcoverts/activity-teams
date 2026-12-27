<?php

namespace App\Tours\Manager;

use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\MerchandiseBackorders\MerchandiseBackorderResource;
use App\Filament\Teams\Resources\MerchandiseBackorders\Pages\ManageMerchandiseBackorders;
use App\Models\MerchandiseOrderLine;
use App\Models\MerchandiseSupplier;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

class MerchandiseBackordersTour implements Tour
{
    public const KEY = 'manager.merchandise-backorders';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 84;
    }

    public function label(): string
    {
        return __('Order from suppliers');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'backorders',
            'supplier',
            'manufacturer',
            'order from',
            'merchandise',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ManageMerchandiseBackorders::class,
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

        return $this->needsOrdering($tenant) && $this->hasOrderableSupplier($tenant);
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs an accepted order that still needs ordering from a supplier.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        $tenant = $this->shopTeam($user);

        if (! $tenant instanceof Team) {
            return null;
        }

        try {
            return MerchandiseBackorderResource::getUrl(panel: 'teams', tenant: $tenant);
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open backorders');
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * Soft walkthrough: choose supplier, tick a draft, peek at Send without committing.
     *
     * @return list<TourStep>
     */
    public function steps(): array
    {
        $send = __('Send');

        return [
            TourStep::make(
                null,
                __('Order from suppliers'),
                __('When cupboard stock cannot cover an accepted order, build a supplier draft on Backorders.'),
            ),
            TourStep::make(
                'teams.merchandise.backorders.supplier',
                __('Supplier'),
                __('Choose the supplier for the lines you need to order. The tour moves on to the draft board once you pick one with lines to order.'),
                'bottom',
            )->advanceOnChoice(),
            TourStep::make(
                'teams.merchandise.backorders.board',
                __('Current draft'),
                __('Tick lines to include. A draft is created when you include the first line. Stop before sending if you are only exploring.'),
                'bottom',
            )->ensure(TourEnsure::MerchandiseBackordersBoardReady)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.merchandise.backorders.send',
                $send,
                __(':send unlocks once you tick at least one line on the draft. It asks you to confirm, then locks the order for that supplier so you can export a CSV for them.', [
                    'send' => '<strong>'.$send.'</strong>',
                ]),
                'left',
            )->onlyWhenDisabled(),
            TourStep::make(
                'teams.merchandise.backorders.send',
                $send,
                __('Open :send when the draft has lines. Stop before confirming if you are only exploring — it really locks the order for that supplier.', [
                    'send' => '<strong>'.$send.'</strong>',
                ]),
                'left',
            )->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::softModal(
                TourEnsure::MerchandiseSendBackorderModalOpen,
                __('Send backorder'),
                __('Confirm only when you mean to send. You can export a CSV for the supplier afterwards.'),
            ),
            TourStep::make(
                null,
                __('Done'),
                __('After you send, Goods-in covers arrivals and Picking covers handing items to members.'),
            )->ensure(TourEnsure::ModalClosed),
        ];
    }

    private function needsOrdering(Team $team): bool
    {
        return $this->acceptedLines($team)->needsOrdering()->exists();
    }

    private function hasOrderableSupplier(Team $team): bool
    {
        return MerchandiseSupplier::query()
            ->forTeam($team)
            ->where(function (Builder $suppliers) use ($team): void {
                $suppliers
                    ->whereHas(
                        'backorders',
                        fn (Builder $orders): Builder => $orders->whereBelongsTo($team),
                    )
                    ->orWhereExists(function ($query) use ($team): void {
                        $query->selectRaw('1')
                            ->from('merchandise_order_lines')
                            ->join(
                                'merchandise_items',
                                'merchandise_items.id',
                                '=',
                                'merchandise_order_lines.merchandise_item_id',
                            )
                            ->join(
                                'merchandise_orders',
                                'merchandise_orders.id',
                                '=',
                                'merchandise_order_lines.merchandise_order_id',
                            )
                            ->whereColumn(
                                'merchandise_items.merchandise_supplier_id',
                                'merchandise_suppliers.id',
                            )
                            ->where('merchandise_items.team_id', $team->getKey())
                            ->where('merchandise_orders.team_id', $team->getKey())
                            ->where('merchandise_orders.status', MerchandiseOrderStatus::Accepted)
                            ->whereNull('merchandise_order_lines.merchandise_backorder_id');
                    });
            })
            ->exists();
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
