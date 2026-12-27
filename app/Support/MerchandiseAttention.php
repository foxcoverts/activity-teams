<?php

namespace App\Support;

use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Filament\Teams\Pages\MerchandiseGoodsIn;
use App\Filament\Teams\Pages\MerchandisePicking;
use App\Filament\Teams\Resources\MerchandiseOrders\MerchandiseOrderResource;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

final readonly class MerchandiseAttention
{
    public function __construct(
        private Team $team,
        private ?User $viewer = null,
    ) {}

    public static function for(Team $team, ?User $viewer = null): self
    {
        return new self($team, $viewer ?? auth()->user());
    }

    public function isAvailable(): bool
    {
        return $this->team->featureEnabled(TeamFeature::Shop)
            && $this->viewer instanceof User
            && $this->viewer->manages($this->team);
    }

    /**
     * Every Shop summary, including tiles that are currently hidden because their count is zero.
     *
     * @return list<array{key: string, label: string, description: string}>
     */
    public static function summaries(): array
    {
        return [
            [
                'key' => 'new_orders',
                'label' => __('New orders'),
                'description' => __('Submitted orders waiting to be accepted or declined. Opens Orders filtered to those orders.'),
            ],
            [
                'key' => 'update_invoice',
                'label' => __('Payment request out of date'),
                'description' => __('The treasurer was last asked for a different amount. Open the order and send Update payment request. That clears this status.'),
            ],
            [
                'key' => 'needs_ordering',
                'label' => __('Needs ordering'),
                'description' => __('Accepted orders with at least one line that cupboard stock cannot cover, and that is not yet on a sent supplier order. Opens Orders filtered to those orders.'),
            ],
            [
                'key' => 'ready_to_pick',
                'label' => __('Ready to pick'),
                'description' => __('Lines that can be handed to the member now. Opens Picking.'),
            ],
            [
                'key' => 'on_order',
                'label' => __('On order'),
                'description' => __('Lines waiting for a supplier delivery. Opens Goods-in.'),
            ],
            [
                'key' => 'unpaid',
                'label' => __('Awaiting payment'),
                'description' => __('Accepted orders that still have an amount due. Opens Orders filtered to unpaid orders.'),
            ],
        ];
    }

    /**
     * @return list<array{key: string, label: string, value: int, href: string, color: array<int, string>, actionable: bool}>
     */
    public function items(): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $tenant = Filament::getTenant();
        $urlParams = $tenant instanceof Team ? ['tenant' => $tenant] : [];
        $labels = collect(self::summaries())->mapWithKeys(
            fn (array $summary): array => [$summary['key'] => $summary['label']],
        );

        $definitions = [
            [
                'key' => 'new_orders',
                'label' => $labels['new_orders'],
                'value' => $this->newOrdersCount(),
                'href' => self::newOrdersUrl($this->team),
                'color' => Palette::uncertain(),
                'actionable' => true,
            ],
            [
                'key' => 'update_invoice',
                'label' => $labels['update_invoice'],
                'value' => $this->updateInvoiceCount(),
                'href' => self::ordersIndexUrl($this->team, [
                    'summary' => ['value' => 'invoice_update'],
                    'user_id' => ['value' => 'all'],
                ]),
                'color' => Palette::uncertain(),
                'actionable' => true,
            ],
            [
                'key' => 'needs_ordering',
                'label' => $labels['needs_ordering'],
                'value' => $this->needsOrderingCount(),
                'href' => self::ordersIndexUrl($this->team, [
                    'summary' => ['value' => 'needs_ordering'],
                    'user_id' => ['value' => 'all'],
                ]),
                'color' => Palette::uncertain(),
                'actionable' => true,
            ],
            [
                'key' => 'ready_to_pick',
                'label' => $labels['ready_to_pick'],
                'value' => $this->readyToPickCount(),
                'href' => MerchandisePicking::getUrl($urlParams),
                'color' => Palette::positive(),
                'actionable' => true,
            ],
            [
                'key' => 'on_order',
                'label' => $labels['on_order'],
                'value' => $this->onOrderCount(),
                'href' => MerchandiseGoodsIn::getUrl($urlParams),
                'color' => Palette::neutral(),
                'actionable' => false,
            ],
            [
                'key' => 'unpaid',
                'label' => $labels['unpaid'],
                'value' => $this->unpaidCount(),
                'href' => self::ordersIndexUrl($this->team, [
                    'payment' => ['value' => 'unpaid'],
                    'user_id' => ['value' => 'all'],
                ]),
                'color' => Palette::neutral(),
                'actionable' => false,
            ],
        ];

        return array_values(array_filter(
            $definitions,
            fn (array $item): bool => $item['value'] > 0,
        ));
    }

    public function total(): int
    {
        return array_sum(array_column($this->items(), 'value'));
    }

    public function actionableTotal(): int
    {
        return array_sum(array_map(
            fn (array $item): int => $item['actionable'] ? $item['value'] : 0,
            $this->items(),
        ));
    }

    /**
     * Orders list filtered to submitted orders from every member (review needed).
     */
    public static function newOrdersUrl(Team $team): string
    {
        return self::ordersIndexUrl($team, [
            'status' => ['value' => MerchandiseOrderStatus::Submitted->value],
            'user_id' => ['value' => 'all'],
        ]);
    }

    /**
     * @param  array<string, array{value: mixed}|mixed>  $filters
     */
    public static function ordersIndexUrl(Team $team, array $filters = []): string
    {
        $tenant = Filament::getTenant();
        $urlParams = $tenant instanceof Team ? ['tenant' => $tenant] : ['tenant' => $team];

        return MerchandiseOrderResource::getUrl('index', [
            ...$urlParams,
            'filters' => $filters,
        ]);
    }

    private function newOrdersCount(): int
    {
        return MerchandiseOrder::query()
            ->forTeam($this->team)
            ->where('status', MerchandiseOrderStatus::Submitted)
            ->count();
    }

    private function updateInvoiceCount(): int
    {
        return MerchandiseOrder::query()
            ->forTeam($this->team)
            ->treasurerInvoiceNeedsUpdate()
            ->count();
    }

    private function needsOrderingCount(): int
    {
        return $this->acceptedLines()->needsOrdering()->count();
    }

    private function readyToPickCount(): int
    {
        return $this->acceptedLines()->readyToHandOver()->count();
    }

    private function onOrderCount(): int
    {
        return $this->acceptedLines()->onOrder()->count();
    }

    private function unpaidCount(): int
    {
        return MerchandiseOrder::query()
            ->forTeam($this->team)
            ->unpaid()
            ->count();
    }

    /**
     * @return Builder<MerchandiseOrderLine>
     */
    private function acceptedLines(): Builder
    {
        return MerchandiseOrderLine::query()
            ->whereHas(
                'order',
                fn (\Illuminate\Contracts\Database\Query\Builder $orders) => $orders
                    ->whereBelongsTo($this->team)
                    ->where('status', MerchandiseOrderStatus::Accepted),
            );
    }
}
