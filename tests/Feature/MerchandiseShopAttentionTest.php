<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MerchandiseOrderPaymentStatus;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Teams\Pages\Dashboard;
use App\Filament\Teams\Pages\ManagerDashboard;
use App\Filament\Teams\Pages\MerchandiseGoodsIn;
use App\Filament\Teams\Pages\MerchandisePicking;
use App\Filament\Teams\Resources\MerchandiseBackorders\MerchandiseBackorderResource;
use App\Filament\Teams\Resources\MerchandiseHistories\MerchandiseHistoryResource;
use App\Filament\Teams\Resources\MerchandiseOrders\Pages\ListMerchandiseOrders;
use App\Filament\Teams\Resources\MerchandiseSuppliers\MerchandiseSupplierResource;
use App\Filament\Teams\Widgets\Manager\ShopAttentionWidget;
use App\Models\MerchandiseBackorder;
use App\Models\MerchandiseItem;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\MerchandiseSupplier;
use App\Models\Team;
use App\Models\User;
use App\Support\ManagerAttention;
use App\Support\MerchandiseAttention;
use App\Support\Palette;
use Filament\Facades\Filament;
use Filament\Tables\Filters\Indicator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class MerchandiseShopAttentionTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $manager;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->withShop()->create();
        $this->manager = User::factory()->teamManager($this->team)->create();
        $this->member = User::factory()->teamMember($this->team)->create();

        $this->actingAs($this->manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($this->team);
    }

    public function test_shop_attention_stays_lazy_for_normal_browsing(): void
    {
        // Tours eager-load below-the-fold widgets; do not disable lazy loading here.
        $this->assertTrue(ShopAttentionWidget::isLazyLoaded());
    }

    public function test_shop_attention_hidden_when_shop_off_or_non_manager(): void
    {
        $teamWithoutShop = Team::factory()->create();
        $managerWithoutShop = User::factory()->teamManager($teamWithoutShop)->create();

        $this->actingAs($managerWithoutShop);
        Filament::setTenant($teamWithoutShop);

        $this->assertFalse(ShopAttentionWidget::canView());
        $this->assertSame(0, MerchandiseAttention::for($teamWithoutShop, $managerWithoutShop)->total());

        $this->actingAs($this->member);
        Filament::setTenant($this->team);

        $this->assertFalse(ShopAttentionWidget::canView());
    }

    public function test_shop_attention_shows_new_orders_and_hides_when_empty(): void
    {
        $this->assertFalse(ShopAttentionWidget::canView());

        MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);

        $attention = MerchandiseAttention::for($this->team, $this->manager);
        $items = collect($attention->items())->keyBy('key');

        $this->assertTrue(ShopAttentionWidget::canView());
        $this->assertSame(1, $items['new_orders']['value']);
        $this->assertSame(
            MerchandiseAttention::newOrdersUrl($this->team),
            $items['new_orders']['href'],
        );
        $this->assertStringContainsString('status', $items['new_orders']['href']);
        $this->assertStringContainsString('submitted', $items['new_orders']['href']);
        $this->assertStringContainsString('all', $items['new_orders']['href']);

        Livewire::test(ShopAttentionWidget::class)
            ->assertOk()
            ->assertSee(__('New orders'));

        $page = Livewire::test(ListMerchandiseOrders::class)->assertOk();
        $this->assertSeeLivewireIn($page, ShopAttentionWidget::class);
    }

    public function test_shop_attention_new_orders_link_is_a_tour_target(): void
    {
        MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);

        // Widget stays lazy on full page loads; tours resume the placeholder. Assert the
        // mounted widget itself exposes the New orders tour target.
        Livewire::test(ShopAttentionWidget::class)
            ->assertOk()
            ->assertSee('data-tour="teams.merchandise.shop-attention-new-orders"', false);
    }

    public function test_orders_list_hides_shop_attention_for_members(): void
    {
        MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->member);
        Filament::setTenant($this->team);

        $page = Livewire::test(ListMerchandiseOrders::class)->assertOk();
        $this->assertDontSeeLivewireIn($page, ShopAttentionWidget::class);
    }

    public function test_on_order_keeps_widget_without_counting_toward_badge_actionables(): void
    {
        $supplier = MerchandiseSupplier::factory()->for($this->team)->create();
        $item = MerchandiseItem::factory()->for($this->team)->create([
            'merchandise_supplier_id' => $supplier->getKey(),
        ]);
        $variant = $item->variants()->firstOrFail();
        $variant->forceFill(['stock_quantity' => 0])->save();

        $order = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
            'amount_due' => 0,
            'paid_at' => now()->subDay(),
        ]);

        $backorder = MerchandiseBackorder::factory()->forSupplier($supplier)->sent()->create();

        MerchandiseOrderLine::factory()->for($order, 'order')->create([
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'merchandise_backorder_id' => $backorder->getKey(),
            'quantity' => 1,
            'handed_over_quantity' => 0,
            'arrived_at' => null,
        ]);

        $attention = MerchandiseAttention::for($this->team, $this->manager);
        $items = collect($attention->items())->keyBy('key');

        $this->assertSame(1, $items['on_order']['value']);
        $this->assertSame(0, $attention->actionableTotal());
        $this->assertGreaterThan(0, $attention->total());
        $this->assertTrue(ShopAttentionWidget::canView());
        $this->assertStringContainsString('goods-in', $items['on_order']['href']);

        $summary = ManagerAttention::for($this->team, $this->manager)->computeSummary(includeBookings: false);
        $this->assertSame(0, $summary['total']);
    }

    public function test_orders_payment_and_needs_ordering_filters(): void
    {
        $submitted = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);
        $paid = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'amount_due' => 10,
            'paid_at' => now(),
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
        ]);
        $unpaid = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'amount_due' => 12,
            'paid_at' => null,
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
        ]);

        Livewire::test(ListMerchandiseOrders::class)
            ->set('tableFilters.user_id.value', 'all')
            ->set('tableFilters.status.value', MerchandiseOrderStatus::Submitted->value)
            ->assertCanSeeTableRecords([$submitted])
            ->assertCanNotSeeTableRecords([$paid, $unpaid]);

        Livewire::test(ListMerchandiseOrders::class)
            ->set('tableFilters.user_id.value', 'all')
            ->assertTableFilterExists('payment', function (EnumSelectFilter $filter): bool {
                $options = $filter->getFormField()->getOptions();
                $unpaidLabel = $options[MerchandiseOrderPaymentStatus::Unpaid->value];
                $paidLabel = $options[MerchandiseOrderPaymentStatus::Paid->value];

                return ! isset($options[MerchandiseOrderPaymentStatus::None->value])
                    && is_string($unpaidLabel) && str_contains($unpaidLabel, '<svg')
                    && is_string($paidLabel) && str_contains($paidLabel, '<svg');
            })
            ->filterTable('payment', MerchandiseOrderPaymentStatus::Unpaid)
            ->assertCanSeeTableRecords([$unpaid])
            ->assertCanNotSeeTableRecords([$paid, $submitted])
            ->filterTable('payment', MerchandiseOrderPaymentStatus::Paid)
            ->assertCanSeeTableRecords([$paid])
            ->assertCanNotSeeTableRecords([$unpaid, $submitted]);

        $supplier = MerchandiseSupplier::factory()->for($this->team)->create();
        $item = MerchandiseItem::factory()->for($this->team)->create([
            'merchandise_supplier_id' => $supplier->getKey(),
        ]);
        $variant = $item->variants()->firstOrFail();
        $variant->forceFill(['stock_quantity' => 0])->save();

        MerchandiseOrderLine::factory()->for($unpaid, 'order')->create([
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'quantity' => 1,
            'handed_over_quantity' => 0,
            'merchandise_backorder_id' => null,
        ]);

        Livewire::test(ListMerchandiseOrders::class)
            ->set('tableFilters.user_id.value', 'all')
            ->assertTableFilterExists('summary')
            ->filterTable('summary', 'needs_ordering')
            ->assertCanSeeTableRecords([$unpaid])
            ->assertCanNotSeeTableRecords([$paid]);
    }

    public function test_summary_payment_request_filter_lists_only_orders_whose_amount_due_changed(): void
    {
        $outOfDate = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'amount_due' => 12,
            'paid_at' => null,
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
            'treasurer_invoice_requested_at' => now()->subDay(),
            'treasurer_invoice_amount_due' => 10,
        ]);
        $stillCurrent = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'amount_due' => 12,
            'paid_at' => null,
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
            'treasurer_invoice_requested_at' => now()->subDay(),
            'treasurer_invoice_amount_due' => 12,
        ]);
        $paidAfterChange = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'amount_due' => 12,
            'paid_at' => now(),
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
            'treasurer_invoice_requested_at' => now()->subDay(),
            'treasurer_invoice_amount_due' => 10,
        ]);

        Livewire::test(ListMerchandiseOrders::class)
            ->set('tableFilters.user_id.value', 'all')
            ->filterTable('summary', 'invoice_update')
            ->assertCanSeeTableRecords([$outOfDate])
            ->assertCanNotSeeTableRecords([$stillCurrent, $paidAfterChange]);
    }

    public function test_attention_filters_show_unprefixed_summary_pills(): void
    {
        $list = Livewire::test(ListMerchandiseOrders::class)
            ->set('tableFilters.user_id.value', 'all')
            ->filterTable('summary', 'needs_ordering');

        $needsOrdering = $this->attentionIndicator($list->instance()->getTable()->getFilterIndicators(), __('Needs ordering'));
        $this->assertSame(__('Needs ordering'), $this->renderedText($needsOrdering->getLabel()));
        $this->assertSame(Palette::uncertain(), $needsOrdering->getColor());

        $list->filterTable('summary', 'invoice_update');
        $outOfDate = $this->attentionIndicator($list->instance()->getTable()->getFilterIndicators(), __('Payment request out of date'));
        $this->assertSame(__('Payment request out of date'), $this->renderedText($outOfDate->getLabel()));
        $this->assertSame(Palette::uncertain(), $outOfDate->getColor());
    }

    public function test_shop_attention_payment_tile_uses_out_of_date_label_and_summary_link(): void
    {
        MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'amount_due' => 12,
            'paid_at' => null,
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
            'treasurer_invoice_requested_at' => now()->subDay(),
            'treasurer_invoice_amount_due' => 10,
        ]);

        $attention = MerchandiseAttention::for($this->team, $this->manager);
        $items = collect($attention->items())->keyBy('key');

        $this->assertSame(__('Payment request out of date'), $items['update_invoice']['label']);
        $this->assertStringContainsString('summary', $items['update_invoice']['href']);
        $this->assertStringContainsString('invoice_update', $items['update_invoice']['href']);
        $this->assertStringContainsString('all', $items['update_invoice']['href']);

        Livewire::test(ShopAttentionWidget::class)
            ->assertOk()
            ->assertSee(__('Payment request out of date'));
    }

    public function test_shop_summary_help_lists_every_summary_and_how_to_clear_out_of_date_payment(): void
    {
        MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);

        Livewire::test(ShopAttentionWidget::class)
            ->assertOk()
            ->mountAction('shopSummaryHelp')
            ->assertMountedActionModalSee([
                __('Shop summary'),
                __('New orders'),
                __('Submitted orders waiting to be accepted or declined. Opens Orders filtered to those orders.'),
                __('Payment request out of date'),
                __('The treasurer was last asked for a different amount. Open the order and send Update payment request. That clears this status.'),
                __('Needs ordering'),
                __('Accepted orders with at least one line that cupboard stock cannot cover, and that is not yet on a sent supplier order. Opens Orders filtered to those orders.'),
                __('Ready to pick'),
                __('Lines that can be handed to the member now. Opens Picking.'),
                __('On order'),
                __('Lines waiting for a supplier delivery. Opens Goods-in.'),
                __('Awaiting payment'),
                __('Accepted orders that still have an amount due. Opens Orders filtered to unpaid orders.'),
            ]);
    }

    /**
     * @param  array<int, Indicator>  $indicators
     */
    private function attentionIndicator(array $indicators, string $label): Indicator
    {
        foreach ($indicators as $indicator) {
            if ($this->renderedText($indicator->getLabel()) === $label) {
                return $indicator;
            }
        }

        $this->fail("Missing filter pill [{$label}].");
    }

    public function test_goods_in_page_lists_sent_backorders_with_pending_lines(): void
    {
        $supplier = MerchandiseSupplier::factory()->for($this->team)->create();
        $item = MerchandiseItem::factory()->for($this->team)->create([
            'merchandise_supplier_id' => $supplier->getKey(),
        ]);
        $variant = $item->variants()->firstOrFail();

        $order = MerchandiseOrder::factory()->for($this->team)->for($this->member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'submitted_at' => now()->subDay(),
            'accepted_at' => now()->subDay(),
            'amount_due' => 0,
            'paid_at' => now(),
        ]);

        $pending = MerchandiseBackorder::factory()->forSupplier($supplier)->sent()->create();
        $complete = MerchandiseBackorder::factory()->forSupplier($supplier)->sent()->create([
            'sent_at' => now()->subHour(),
        ]);

        MerchandiseOrderLine::factory()->for($order, 'order')->create([
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'merchandise_backorder_id' => $pending->getKey(),
            'quantity' => 1,
            'arrived_at' => null,
        ]);
        MerchandiseOrderLine::factory()->for($order, 'order')->create([
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'merchandise_backorder_id' => $complete->getKey(),
            'quantity' => 1,
            'arrived_at' => now(),
        ]);

        Livewire::test(MerchandiseGoodsIn::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$complete]);
    }

    public function test_merchandise_nav_parents_and_slugs(): void
    {
        $this->assertSame('Orders', MerchandiseBackorderResource::getNavigationParentItem());
        $this->assertSame('Orders', MerchandiseHistoryResource::getNavigationParentItem());
        $this->assertSame('Orders', MerchandisePicking::getNavigationParentItem());
        $this->assertSame('Orders', MerchandiseGoodsIn::getNavigationParentItem());
        $this->assertSame('Items', MerchandiseSupplierResource::getNavigationParentItem());
        $this->assertSame('order-history', MerchandiseHistoryResource::getSlug());
        $this->assertSame('backorders', MerchandiseBackorderResource::getSlug());
        $this->assertSame('Overview', Dashboard::getNavigationLabel());
        $this->assertNull(ManagerDashboard::getNavigationGroup());
        $this->assertSame(-4, ManagerDashboard::getNavigationSort());
    }
}
