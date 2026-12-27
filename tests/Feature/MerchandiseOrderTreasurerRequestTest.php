<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AcceptMerchandiseOrderAction;
use App\Actions\RequestMerchandiseOrderTreasurerInvoiceAction;
use App\Mail\MerchandiseOrderTreasurerRequestMail;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class MerchandiseOrderTreasurerRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_treasurer_request_asks_to_arrange_payment(): void
    {
        Mail::fake();

        [$manager, $order] = $this->unpaidApprovedOrderWithoutTreasurerRequest();

        $this->actingAs($manager);
        resolve(RequestMerchandiseOrderTreasurerInvoiceAction::class)(
            $order,
            $manager,
            'treasurer@example.test',
        );

        Mail::assertQueued(MerchandiseOrderTreasurerRequestMail::class, fn (MerchandiseOrderTreasurerRequestMail $mail): bool => $mail->order->is($order)
            && $mail->isUpdate === false
            && $mail->envelope()->subject === __('Please arrange payment for :name', [
                'name' => $order->user?->name,
            ]));

        $order = $order->fresh();
        $this->assertInstanceOf(Carbon::class, $order->treasurer_invoice_requested_at);
        $this->assertSame('20.00', $order->treasurer_invoice_amount_due);
        $this->assertInstanceOf(MerchandiseOrder::class, $order);
        $this->assertFalse($order->treasurerInvoiceNeedsUpdate());
    }

    public function test_resend_with_same_amount_due_stays_a_new_request_wording(): void
    {
        Mail::fake();

        $team = Team::factory()->withShop()->create([
            'treasurer_email' => 'treasurer@example.test',
        ]);
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create(['name' => 'Alex Member']);
        $order = MerchandiseOrder::factory()->for($team)->for($member, 'user')->withLine([
            'unit_price' => '20.00',
            'accepted_unit_price' => '20.00',
            'quantity' => 1,
        ])->create();

        $this->actingAs($manager);
        resolve(AcceptMerchandiseOrderAction::class)(
            $order,
            $manager,
            null,
            'treasurer@example.test',
        );

        $order = $order->fresh();
        $this->assertInstanceOf(MerchandiseOrder::class, $order);
        $this->assertFalse($order->treasurerInvoiceNeedsUpdate());

        resolve(RequestMerchandiseOrderTreasurerInvoiceAction::class)(
            $order,
            $manager,
            'treasurer@example.test',
        );

        Mail::assertQueued(MerchandiseOrderTreasurerRequestMail::class, fn (MerchandiseOrderTreasurerRequestMail $mail): bool => $mail->order->is($order) && $mail->isUpdate === false);
    }

    public function test_resend_after_amount_due_change_asks_to_update_the_payment_request(): void
    {
        Mail::fake();

        $team = Team::factory()->withShop()->create([
            'treasurer_email' => 'treasurer@example.test',
        ]);
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create(['name' => 'Alex Member']);
        $order = MerchandiseOrder::factory()->for($team)->for($member, 'user')->withLine([
            'unit_price' => '20.00',
            'accepted_unit_price' => '20.00',
            'quantity' => 1,
        ])->create();

        $this->actingAs($manager);
        resolve(AcceptMerchandiseOrderAction::class)(
            $order,
            $manager,
            null,
            'treasurer@example.test',
        );

        $order = $order->fresh();
        $this->assertInstanceOf(MerchandiseOrder::class, $order);
        $order->update(['amount_due' => '12.00']);
        $this->assertTrue($order->fresh()->treasurerInvoiceNeedsUpdate());

        resolve(RequestMerchandiseOrderTreasurerInvoiceAction::class)(
            $order->fresh(),
            $manager,
            'treasurer@example.test',
        );

        Mail::assertQueued(MerchandiseOrderTreasurerRequestMail::class, fn (MerchandiseOrderTreasurerRequestMail $mail): bool => $mail->order->is($order)
            && $mail->isUpdate
            && $mail->envelope()->subject === __('Order changed for :name — please sort payment difference', [
                'name' => $order->user?->name,
            ]));

        $order = $order->fresh();
        $this->assertSame('12.00', $order->treasurer_invoice_amount_due);
        $this->assertInstanceOf(MerchandiseOrder::class, $order);
        $this->assertFalse($order->treasurerInvoiceNeedsUpdate());
    }

    /**
     * @return array{0: User, 1: MerchandiseOrder}
     */
    private function unpaidApprovedOrderWithoutTreasurerRequest(): array
    {
        $team = Team::factory()->withShop()->create([
            'treasurer_email' => 'treasurer@example.test',
        ]);
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create(['name' => 'Alex Member']);

        $order = MerchandiseOrder::factory()->for($team)->for($member, 'user')->accepted()->withLine([
            'unit_price' => '20.00',
            'accepted_unit_price' => '20.00',
            'quantity' => 1,
        ])->create([
            'amount_due' => '20.00',
            'paid_at' => null,
            'treasurer_invoice_requested_at' => null,
            'treasurer_invoice_amount_due' => null,
        ]);

        return [$manager, $order];
    }
}
