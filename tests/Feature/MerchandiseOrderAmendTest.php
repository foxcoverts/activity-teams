<?php

namespace Tests\Feature;

use App\Actions\AmendMerchandiseOrderLineAction;
use App\Actions\ApproveMerchandiseOrderAction;
use App\Actions\CancelMerchandiseOrderAction;
use App\Actions\ReopenMerchandiseOrderAction;
use App\Actions\ReorderMerchandiseOrderAction;
use App\Actions\RequestMerchandiseOrderTreasurerInvoiceAction;
use App\Actions\RestoreRejectedMerchandiseOrderForReviewAction;
use App\Actions\SubmitMerchandiseOrderAction;
use App\Enums\MerchandiseAvailability;
use App\Enums\MerchandiseOrderStatus;
use App\Filament\Support\MerchandiseLineEditSchema;
use App\Filament\Teams\Resources\MerchandiseBasketLines\Pages\ListMerchandiseBasketLines;
use App\Filament\Teams\Resources\MerchandiseOrders\Pages\ViewMerchandiseOrder;
use App\Filament\Teams\Resources\MerchandiseOrders\RelationManagers\ItemsRelationManager;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseItem;
use App\Models\MerchandiseItemOptionAxis;
use App\Models\MerchandiseItemOptionValue;
use App\Models\MerchandiseItemVariant;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\Team;
use App\Models\User;
use App\Notifications\MerchandiseOrderAmountDueChangedNotification;
use App\Notifications\MerchandiseOrderRejectedNotification;
use App\Notifications\MerchandiseOrderSubmittedNotification;
use App\Support\MerchandiseLineAvailability;
use App\Support\MerchandiseReopenDiff;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MerchandiseOrderAmendTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_reopen_submitted_order_into_amending_basket(): void
    {
        [$team, $member, $order] = $this->submittedOrder();

        $this->actingAs($member);

        $result = app(ReopenMerchandiseOrderAction::class)($order, $member, replaceExisting: true);

        $this->assertFalse($result['requires_replace_confirm']);
        $this->assertSame(MerchandiseOrderStatus::Amending, $order->fresh()->status);
        $this->assertSame(MerchandiseOrderStatus::Submitted->value, $order->fresh()->amending_from);
        $this->assertSame(1, MerchandiseBasketLine::query()->forTeamUser($team, $member)->count());
        $this->assertSame((string) $order->getKey(), MerchandiseBasketMeta::reopenOrderId($team, $member));
        $this->assertFalse($order->fresh()->canBeReviewed());
    }

    public function test_identical_reopen_submit_restores_prior_status_without_manager_notice(): void
    {
        Notification::fake();

        [$team, $member, $order] = $this->submittedOrder();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($member);
        app(ReopenMerchandiseOrderAction::class)($order, $member, replaceExisting: true);

        $result = app(SubmitMerchandiseOrderAction::class)($team, $member);

        $this->assertSame('unchanged', $result['outcome']);
        $this->assertSame(MerchandiseOrderStatus::Submitted, $result['order']->status);
        $this->assertNull($result['order']->amending_from);
        $this->assertSame(0, MerchandiseBasketLine::query()->forTeamUser($team, $member)->count());
        Notification::assertNotSentTo($manager, MerchandiseOrderSubmittedNotification::class);
    }

    public function test_identical_reopen_submit_from_rejected_resubmits_for_review(): void
    {
        Notification::fake();

        [$team, $member, $order] = $this->submittedOrder();
        $manager = User::factory()->teamManager($team)->create();

        $order->update([
            'status' => MerchandiseOrderStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => 'Please check the sizes',
        ]);

        $this->actingAs($member);
        app(ReopenMerchandiseOrderAction::class)($order->fresh(), $member, replaceExisting: true);

        $result = app(SubmitMerchandiseOrderAction::class)($team, $member);

        $this->assertSame('resubmitted', $result['outcome']);
        $this->assertSame(MerchandiseOrderStatus::Submitted, $result['order']->status);
        $this->assertNull($result['order']->amending_from);
        $this->assertNull($result['order']->rejection_reason);
        $this->assertNull($result['order']->rejected_at);
        $this->assertSame(MerchandiseOrderStatus::Rejected->value, $result['order']->prior_review_status);
        $this->assertNotNull($result['order']->resubmitted_at);
        $this->assertTrue($result['order']->canBeReviewed());
        $this->assertSame(0, MerchandiseBasketLine::query()->forTeamUser($team, $member)->count());
        Notification::assertSentTo($manager, MerchandiseOrderSubmittedNotification::class);
    }

    public function test_manager_review_returns_rejected_order_to_submitted_and_clears_rejected_inbox(): void
    {
        Mail::fake();

        [$team, $member, $order] = $this->submittedOrder();
        $manager = User::factory()->teamManager($team)->create();

        $order->update([
            'status' => MerchandiseOrderStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => 'Please check the sizes',
        ]);
        $order = $order->fresh();

        $member->notify(new MerchandiseOrderRejectedNotification($order));
        $this->assertNull($member->notifications()->where('type', MerchandiseOrderRejectedNotification::class)->first()?->read_at);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewMerchandiseOrder::class, ['record' => $order->getKey()])
            ->assertActionVisible('review')
            ->callAction('review')
            ->assertRedirect(ViewMerchandiseOrder::getUrl(['record' => $order]));

        $order = $order->fresh();
        $this->assertSame(MerchandiseOrderStatus::Submitted, $order->status);
        $this->assertNull($order->rejected_at);
        $this->assertNull($order->rejection_reason);
        $this->assertSame(MerchandiseOrderStatus::Rejected->value, $order->prior_review_status);
        $this->assertNotNull($order->resubmitted_at);
        $this->assertTrue($order->canBeReviewed());
        $this->assertSame(0, MerchandiseBasketLine::query()->forTeamUser($team, $member)->count());
        $this->assertNotNull($member->notifications()->where('type', MerchandiseOrderRejectedNotification::class)->first()?->read_at);

        Livewire::test(ViewMerchandiseOrder::class, ['record' => $order->getKey()])
            ->assertSuccessful()
            ->assertActionHidden('review')
            ->assertActionHidden('reopen');

        app(ApproveMerchandiseOrderAction::class)($order, $manager, null, 'treasurer@example.test');
        $this->assertSame(MerchandiseOrderStatus::Approved, $order->fresh()->status);
    }

    public function test_manager_who_owns_rejected_order_sees_review_not_member_reopen(): void
    {
        $team = Team::factory()->withShop()->create();
        $manager = User::factory()->teamManager($team)->create();
        $item = MerchandiseItem::factory()->for($team)->withImage()->create();
        $variant = $item->variants()->firstOrFail();

        $order = MerchandiseOrder::factory()->for($team)->for($manager, 'user')->create([
            'status' => MerchandiseOrderStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => 'Check sizes with the member',
        ]);
        MerchandiseOrderLine::factory()->for($order, 'order')->create([
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'item_title' => $item->title,
            'variant_label' => $variant->label,
            'unit_price' => '12.00',
            'approved_unit_price' => '12.00',
            'quantity' => 1,
        ]);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewMerchandiseOrder::class, ['record' => $order->getKey()])
            ->assertSuccessful()
            ->assertActionVisible('review')
            ->assertActionHidden('reopen');
    }

    public function test_member_sees_reopen_not_review_on_rejected_order(): void
    {
        [$team, $member, $order] = $this->submittedOrder();

        $order->update([
            'status' => MerchandiseOrderStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => 'Please check the sizes',
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewMerchandiseOrder::class, ['record' => $order->getKey()])
            ->assertSuccessful()
            ->assertActionVisible('reopen')
            ->assertActionHidden('review');
    }

    public function test_member_cannot_restore_rejected_order_for_review(): void
    {
        [$team, $member, $order] = $this->submittedOrder();

        $order->update([
            'status' => MerchandiseOrderStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => 'Please check the sizes',
        ]);

        $this->actingAs($member);

        $this->expectException(ValidationException::class);
        app(RestoreRejectedMerchandiseOrderForReviewAction::class)($order->fresh(), $member);
    }

    public function test_identical_reopen_submit_from_rejected_clears_rejected_inbox(): void
    {
        [$team, $member, $order] = $this->submittedOrder();
        User::factory()->teamManager($team)->create();

        $order->update([
            'status' => MerchandiseOrderStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => 'Please check the sizes',
        ]);
        $order = $order->fresh();

        $member->notify(new MerchandiseOrderRejectedNotification($order));

        $this->actingAs($member);
        app(ReopenMerchandiseOrderAction::class)($order, $member, replaceExisting: true);
        app(SubmitMerchandiseOrderAction::class)($team, $member);

        $this->assertNotNull($member->notifications()->where('type', MerchandiseOrderRejectedNotification::class)->first()?->read_at);
    }

    public function test_cancel_order_clears_rejected_inbox(): void
    {
        [$team, $member, $order] = $this->submittedOrder();
        $manager = User::factory()->teamManager($team)->create();

        $order->update([
            'status' => MerchandiseOrderStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => 'Please check the sizes',
        ]);
        $order = $order->fresh();

        $member->notify(new MerchandiseOrderRejectedNotification($order));

        $this->actingAs($manager);
        app(CancelMerchandiseOrderAction::class)($order, $manager, allowManager: true, force: true);

        $this->assertSame(MerchandiseOrderStatus::Cancelled, $order->fresh()->status);
        $this->assertNotNull($member->notifications()->where('type', MerchandiseOrderRejectedNotification::class)->first()?->read_at);
    }

    public function test_changed_reopen_submit_from_submitted_renotifies_managers(): void
    {
        Notification::fake();

        [$team, $member, $order] = $this->submittedOrder();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($member);
        app(ReopenMerchandiseOrderAction::class)($order, $member, replaceExisting: true);

        $basketLine = MerchandiseBasketLine::query()->forTeamUser($team, $member)->firstOrFail();
        $basketLine->update(['quantity' => 2]);

        $result = app(SubmitMerchandiseOrderAction::class)($team, $member);

        $this->assertSame('resubmitted', $result['outcome']);
        $this->assertSame(MerchandiseOrderStatus::Submitted, $result['order']->status);
        $this->assertSame(2, $result['order']->lines->first()->quantity);
        Notification::assertSentTo($manager, MerchandiseOrderSubmittedNotification::class);
    }

    public function test_approved_reopen_safe_qty_down_stays_approved(): void
    {
        Mail::fake();

        [$team, $member, $order] = $this->approvedUnpaidOrder(quantity: 3, unitPrice: '10.00', amountDue: '30.00');
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($member);
        app(ReopenMerchandiseOrderAction::class)($order, $member, replaceExisting: true);

        $basketLine = MerchandiseBasketLine::query()->forTeamUser($team, $member)->firstOrFail();
        $basketLine->update(['quantity' => 1]);

        $this->assertSame(
            MerchandiseReopenDiff::SafeOnly,
            MerchandiseReopenDiff::classify($order->fresh()->load('lines'), MerchandiseBasketLine::query()->forTeamUser($team, $member)->get()),
        );

        $result = app(SubmitMerchandiseOrderAction::class)($team, $member);

        $this->assertSame('safe_applied', $result['outcome']);
        $this->assertSame(MerchandiseOrderStatus::Approved, $result['order']->status);
        $this->assertSame(1, $result['order']->lines->first()->quantity);
        $this->assertSame('10.00', $result['order']->amount_due);
        $this->assertTrue($result['order']->treasurerInvoiceNeedsUpdate());

        $notice = $manager->notifications()
            ->where('type', MerchandiseOrderAmountDueChangedNotification::class)
            ->first();
        $this->assertNotNull($notice);
        $this->assertNull($notice->read_at);

        $this->actingAs($manager);
        app(RequestMerchandiseOrderTreasurerInvoiceAction::class)(
            $result['order'],
            $manager,
            'treasurer@example.test',
        );

        $this->assertNotNull($notice->fresh()->read_at);
        $this->assertFalse($result['order']->fresh()->treasurerInvoiceNeedsUpdate());
    }

    public function test_approved_reopen_qty_up_resubmits_with_resubmission_flag(): void
    {
        Notification::fake();

        [$team, $member, $order] = $this->approvedUnpaidOrder(quantity: 1, unitPrice: '10.00', amountDue: '10.00');
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($member);
        app(ReopenMerchandiseOrderAction::class)($order, $member, replaceExisting: true);

        $basketLine = MerchandiseBasketLine::query()->forTeamUser($team, $member)->firstOrFail();
        $basketLine->update(['quantity' => 2]);

        $result = app(SubmitMerchandiseOrderAction::class)($team, $member);

        $this->assertSame('resubmitted', $result['outcome']);
        $this->assertSame(MerchandiseOrderStatus::Submitted, $result['order']->status);
        $this->assertTrue($result['order']->isResubmission());
        $this->assertSame(MerchandiseOrderStatus::Approved->value, $result['order']->prior_review_status);
        Notification::assertSentTo($manager, MerchandiseOrderSubmittedNotification::class);
    }

    public function test_member_can_reduce_approved_unpaid_line_in_place(): void
    {
        [$team, $member, $order] = $this->approvedUnpaidOrder(quantity: 3, unitPrice: '10.00', amountDue: '30.00');
        $line = $order->lines->firstOrFail();

        $this->actingAs($member);

        $result = app(AmendMerchandiseOrderLineAction::class)(
            $line,
            $member,
            1,
            memberSafeReduceOnly: true,
        );

        $this->assertSame(1, $result['line']->quantity);
        $this->assertTrue($result['amount_due_changed']);
        $this->assertSame('10.00', $order->fresh()->amount_due);
        $this->assertSame(MerchandiseOrderStatus::Approved, $order->fresh()->status);
    }

    public function test_member_qty_only_edit_hidden_when_approved_line_quantity_is_one(): void
    {
        [$team, $member, $order] = $this->approvedUnpaidOrder(quantity: 1, unitPrice: '10.00', amountDue: '10.00');
        $line = $order->lines->firstOrFail();

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ItemsRelationManager::class, [
            'ownerRecord' => $order,
            'pageClass' => ViewMerchandiseOrder::class,
        ])
            ->assertSuccessful()
            ->assertTableActionHidden('edit', $line)
            ->assertTableActionVisible('remove', $line);
    }

    public function test_member_qty_only_edit_visible_when_approved_line_quantity_above_one(): void
    {
        [$team, $member, $order] = $this->approvedUnpaidOrder(quantity: 2, unitPrice: '10.00', amountDue: '20.00');
        $line = $order->lines->firstOrFail();

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ItemsRelationManager::class, [
            'ownerRecord' => $order,
            'pageClass' => ViewMerchandiseOrder::class,
        ])
            ->assertSuccessful()
            ->assertTableActionVisible('edit', $line);
    }

    public function test_paid_order_blocks_member_reopen_and_in_place_reduce(): void
    {
        [$team, $member, $order] = $this->approvedUnpaidOrder(quantity: 2, unitPrice: '10.00', amountDue: '20.00');
        $order->update(['paid_at' => now()]);
        $line = $order->lines->firstOrFail();

        $this->actingAs($member);

        $this->assertFalse($order->fresh()->canBeReopenedByMember());

        $this->expectException(ValidationException::class);
        app(AmendMerchandiseOrderLineAction::class)($line, $member, 1, memberSafeReduceOnly: true);
    }

    public function test_reorder_cancelled_order_loads_basket_without_pointer(): void
    {
        [$team, $member, $order] = $this->submittedOrder();
        $order->update([
            'status' => MerchandiseOrderStatus::Cancelled,
            'cancelled_at' => now(),
        ]);

        $this->actingAs($member);
        app(ReorderMerchandiseOrderAction::class)($order, $member, replaceExisting: true);

        $this->assertSame(1, MerchandiseBasketLine::query()->forTeamUser($team, $member)->count());
        $this->assertNull(MerchandiseBasketMeta::reopenOrderId($team, $member));
        $this->assertSame(MerchandiseOrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_stale_basket_line_blocks_submit(): void
    {
        $team = Team::factory()->withShop()->create();
        $member = User::factory()->teamMember($team)->create();
        $item = MerchandiseItem::factory()->for($team)->withImage()->create();
        $variant = $item->variants()->firstOrFail();

        MerchandiseBasketLine::query()->create([
            'team_id' => $team->getKey(),
            'user_id' => $member->getKey(),
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'item_title' => $item->title,
            'variant_label' => $variant->label,
            'quantity' => 1,
        ]);

        $item->update(['availability' => MerchandiseAvailability::Mothballed]);

        $line = MerchandiseBasketLine::query()->forTeamUser($team, $member)->with(['item', 'variant'])->firstOrFail();
        $this->assertNotNull(MerchandiseLineAvailability::forBasketLine($line));

        $this->actingAs($member);
        $this->expectException(ValidationException::class);
        app(SubmitMerchandiseOrderAction::class)($team, $member);
    }

    public function test_view_order_reopen_action_redirects_to_basket(): void
    {
        [$team, $member, $order] = $this->submittedOrder();

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewMerchandiseOrder::class, ['record' => $order->getKey()])
            ->callAction('reopen')
            ->assertRedirect();

        $this->assertSame(MerchandiseOrderStatus::Amending, $order->fresh()->status);

        Livewire::test(ListMerchandiseBasketLines::class)
            ->assertSuccessful()
            ->assertSee(__('Amending order'));
    }

    public function test_basket_edit_modal_uses_option_axes_and_resolves_variant(): void
    {
        $team = Team::factory()->withShop()->create();
        $member = User::factory()->teamMember($team)->create();
        $item = MerchandiseItem::factory()->for($team)->withImage()->create(['title' => 'Hoody']);
        $item->variants()->delete();

        $size = MerchandiseItemOptionAxis::factory()->for($item, 'item')->create([
            'name' => 'Size',
            'sort' => 0,
        ]);
        $sizeM = MerchandiseItemOptionValue::factory()->for($size, 'axis')->create(['label' => 'M', 'sort' => 0]);
        $sizeL = MerchandiseItemOptionValue::factory()->for($size, 'axis')->create(['label' => 'L', 'sort' => 1]);
        $colour = MerchandiseItemOptionAxis::factory()->for($item, 'item')->create([
            'name' => 'Colour',
            'sort' => 1,
        ]);
        $black = MerchandiseItemOptionValue::factory()->for($colour, 'axis')->create(['label' => 'Black', 'sort' => 0]);
        $orange = MerchandiseItemOptionValue::factory()->for($colour, 'axis')->create(['label' => 'Orange', 'sort' => 1]);

        $mBlack = MerchandiseItemVariant::factory()->for($item, 'item')->create([
            'label' => 'M · Black',
            'price' => '20.00',
            'availability' => MerchandiseAvailability::Available,
            'sort' => 0,
        ]);
        $mBlack->optionValues()->sync([$sizeM->getKey(), $black->getKey()]);

        $lBlack = MerchandiseItemVariant::factory()->for($item, 'item')->create([
            'label' => 'L · Black',
            'price' => '22.00',
            'availability' => MerchandiseAvailability::Available,
            'sort' => 1,
        ]);
        $lBlack->optionValues()->sync([$sizeL->getKey(), $black->getKey()]);

        $mOrange = MerchandiseItemVariant::factory()->for($item, 'item')->create([
            'label' => 'M · Orange',
            'price' => '21.00',
            'availability' => MerchandiseAvailability::Available,
            'sort' => 2,
        ]);
        $mOrange->optionValues()->sync([$sizeM->getKey(), $orange->getKey()]);

        $line = MerchandiseBasketLine::query()->create([
            'team_id' => $team->getKey(),
            'user_id' => $member->getKey(),
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $mBlack->getKey(),
            'item_title' => $item->title,
            'variant_label' => $mBlack->label,
            'quantity' => 1,
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $sizeKey = (string) $size->getKey();
        $colourKey = (string) $colour->getKey();
        $item->refresh()->load(['optionAxes.values', 'variants.optionValues']);

        $this->assertSame(
            (string) $lBlack->getKey(),
            MerchandiseLineEditSchema::resolvedVariantId($item, [
                'option_value_ids' => [
                    $sizeKey => (string) $sizeL->getKey(),
                    $colourKey => (string) $black->getKey(),
                ],
            ]),
        );

        Livewire::test(ListMerchandiseBasketLines::class)
            ->mountTableAction('edit', $line)
            ->assertFormFieldExists('option_value_ids.'.$sizeKey)
            ->assertFormFieldExists('option_value_ids.'.$colourKey)
            ->assertTableActionDataSet([
                'quantity' => 1,
                'option_value_ids' => [
                    $sizeKey => (string) $sizeM->getKey(),
                    $colourKey => (string) $black->getKey(),
                ],
            ])
            ->setTableActionData([
                'quantity' => 2,
                'option_value_ids' => [
                    $sizeKey => (string) $sizeL->getKey(),
                    $colourKey => (string) $black->getKey(),
                ],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $line->refresh();
        $this->assertSame(2, $line->quantity);
        $this->assertSame($lBlack->getKey(), $line->merchandise_item_variant_id);
        $this->assertSame('L · Black', $line->variant_label);
    }

    /**
     * @return array{0: Team, 1: User, 2: MerchandiseOrder}
     */
    private function submittedOrder(): array
    {
        $team = Team::factory()->withShop()->create();
        $member = User::factory()->teamMember($team)->create();
        $item = MerchandiseItem::factory()->for($team)->withImage()->create();
        $variant = $item->variants()->firstOrFail();
        $variant->update(['price' => '12.00', 'label' => 'M']);

        $order = MerchandiseOrder::factory()->for($team)->for($member, 'user')->create();
        MerchandiseOrderLine::factory()->for($order, 'order')->create([
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'item_title' => $item->title,
            'variant_label' => $variant->label,
            'unit_price' => '12.00',
            'approved_unit_price' => '12.00',
            'quantity' => 1,
        ]);

        return [$team, $member, $order->fresh()->load('lines')];
    }

    /**
     * @return array{0: Team, 1: User, 2: MerchandiseOrder}
     */
    private function approvedUnpaidOrder(int $quantity, string $unitPrice, string $amountDue): array
    {
        [$team, $member, $order] = $this->submittedOrder();

        $order->update([
            'status' => MerchandiseOrderStatus::Approved,
            'approved_at' => now(),
            'amount_due' => $amountDue,
            'paid_at' => null,
            'treasurer_invoice_requested_at' => now(),
            'treasurer_invoice_amount_due' => $amountDue,
        ]);
        $order->lines->first()->update([
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'approved_unit_price' => $unitPrice,
        ]);

        return [$team, $member, $order->fresh()->load('lines')];
    }
}
