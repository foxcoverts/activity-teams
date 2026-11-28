<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Enums\MembershipRole;
use App\Enums\MerchandiseOrderStatus;
use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\MerchandiseBasketLines\Pages\ListMerchandiseBasketLines;
use App\Mail\CombinedDigestMail;
use App\Mail\MerchandiseBasketStaleMail;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\MerchandiseItem;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Notifications\MerchandiseBasketStaleNotification;
use App\Support\CombinedDigest;
use App\Support\MailPreference;
use App\Support\MerchandiseBasketCatchUp;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

final class MerchandiseBasketStaleNudgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_idle_basket_is_not_due_before_twelve_hours(): void
    {
        [$team, $member] = $this->memberWithBasketLine();

        $this->travel(11)->hours();

        resolve(MerchandiseBasketCatchUp::class)->record();

        $this->assertSame(0, $member->notifications()->count());
        $this->assertNull(MerchandiseBasketMeta::query()->where('user_id', $member->getKey())->value('basket_nudged_at'));
    }

    public function test_idle_basket_records_inbox_and_stamps_nudge_after_twelve_hours(): void
    {
        [$team, $member, $line] = $this->memberWithBasketLine();

        $this->travel(12)->hours();

        resolve(MerchandiseBasketCatchUp::class)->record();

        $this->assertSame(1, $member->notifications()->where('type', MerchandiseBasketStaleNotification::class)->count());
        $row = $member->notifications()->first();
        $this->assertStringContainsString('forgotten items', $row->data['body']);
        $this->assertSame(MailChannel::ShopMail->value, $row->data['mail_channel']);
        $this->assertFalse((bool) $row->data['in_app_only']);
        $this->assertNotNull(
            MerchandiseBasketMeta::query()
                ->where('team_id', $team->getKey())
                ->where('user_id', $member->getKey())
                ->value('basket_nudged_at'),
        );
    }

    public function test_untouched_basket_is_not_nudged_again_after_stamp(): void
    {
        [$team, $member] = $this->memberWithBasketLine();

        $this->travel(12)->hours();
        resolve(MerchandiseBasketCatchUp::class)->record();
        $this->assertSame(1, $member->notifications()->count());

        $this->travel(2)->days();
        resolve(MerchandiseBasketCatchUp::class)->record();

        $this->assertSame(1, $member->notifications()->where('type', MerchandiseBasketStaleNotification::class)->count());
    }

    public function test_editing_a_line_after_nudge_requalifies_after_another_twelve_hours(): void
    {
        $this->travelTo(now()->startOfMinute());

        [$team, $member, $line] = $this->memberWithBasketLine();
        $createdAt = now();

        $this->travelTo($createdAt->copy()->addHours(12));
        resolve(MerchandiseBasketCatchUp::class)->record();
        $member->notifications()->delete();

        $editedAt = $createdAt->copy()->addHours(12)->addMinute();
        $this->travelTo($editedAt);
        $line->update(['quantity' => 3]);

        $this->travelTo($editedAt->copy()->addHours(11));
        resolve(MerchandiseBasketCatchUp::class)->record();
        $this->assertSame(0, $member->fresh()->notifications()->count());

        $this->travelTo($editedAt->copy()->addHours(12));
        resolve(MerchandiseBasketCatchUp::class)->record();
        $this->assertSame(1, $member->fresh()->notifications()->where('type', MerchandiseBasketStaleNotification::class)->count());
    }

    public function test_paused_order_basket_uses_paused_copy(): void
    {
        [$team, $member] = $this->memberWithBasketLine();
        $order = MerchandiseOrder::factory()->for($team)->for($member)->create([
            'status' => MerchandiseOrderStatus::Amending,
            'amending_from' => MerchandiseOrderStatus::Submitted->value,
            'submitted_at' => now()->subDay(),
        ]);
        MerchandiseBasketMeta::setReopenOrder($team, $member, $order);

        $this->travel(12)->hours();
        resolve(MerchandiseBasketCatchUp::class)->record();

        $body = $member->notifications()->first()->data['body'];
        $this->assertStringContainsString('paused', $body);
    }

    public function test_sole_digest_sends_focused_mail_with_line_titles(): void
    {
        Mail::fake();

        [$team, $member, $line] = $this->memberWithBasketLine([
            'item_title' => 'Club hoodie',
            'variant_label' => 'M',
            'quantity' => 2,
        ]);

        $this->travel(12)->hours();
        resolve(CombinedDigest::class)->sendAll();

        Mail::assertQueued(MerchandiseBasketStaleMail::class, fn (MerchandiseBasketStaleMail $mail): bool => $mail->hasTo($member->email)
            && $mail->pausedOrder === false
            && collect($mail->lines)->contains(fn (string $line): bool => str_contains($line, 'Club hoodie')));
        Mail::assertNotQueued(CombinedDigestMail::class);

        $row = $member->notifications()->first();
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
    }

    public function test_multi_digest_counts_basket_notice_without_focused_inventory_mail(): void
    {
        Mail::fake();

        [$team, $member] = $this->memberWithBasketLine(['item_title' => 'Club hoodie']);
        $otherTeam = Team::factory()->withShop()->create(['name' => 'Other climbers']);
        $otherTeam->grant($member, MembershipRole::Member);

        $otherItem = MerchandiseItem::factory()->for($otherTeam)->withImage()->create(['title' => 'Other tee']);
        MerchandiseBasketLine::factory()->forTeamUser($otherTeam, $member, $otherItem)->create([
            'item_title' => 'Other tee',
        ]);

        $this->travel(12)->hours();
        resolve(CombinedDigest::class)->sendAll();

        Mail::assertNotQueued(MerchandiseBasketStaleMail::class);
        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => $mail->hasTo($member->email)
            && $mail->outstanding === 1
            && str_contains($mail->render(), 'new notification'));
        $this->assertSame(
            2,
            $member->fresh()->notifications()->where('type', MerchandiseBasketStaleNotification::class)->count(),
        );
    }

    public function test_shop_mail_opt_out_keeps_inbox_but_skips_email(): void
    {
        Mail::fake();

        [$team, $member] = $this->memberWithBasketLine();
        MailPreference::save($member, MailGroup::Shop, [
            MailChannel::ShopMail->value => '0',
        ]);

        $this->travel(12)->hours();
        resolve(CombinedDigest::class)->sendAll();

        $this->assertSame(1, $member->fresh()->notifications()->where('type', MerchandiseBasketStaleNotification::class)->count());
        Mail::assertNothingOutgoing();
    }

    public function test_shop_off_team_is_skipped(): void
    {
        $team = Team::factory()->create();
        $this->assertFalse($team->featureEnabled(TeamFeature::Shop));
        $member = User::factory()->teamMember($team)->create();
        $item = MerchandiseItem::factory()->for($team)->withImage()->create();
        MerchandiseBasketLine::factory()->forTeamUser($team, $member, $item)->create();

        $this->travel(12)->hours();
        resolve(MerchandiseBasketCatchUp::class)->record();

        $this->assertSame(0, $member->notifications()->count());
    }

    public function test_opening_basket_marks_stale_notice_read(): void
    {
        [$team, $member] = $this->memberWithBasketLine();

        $this->travel(12)->hours();
        resolve(MerchandiseBasketCatchUp::class)->record();
        $this->assertNull($member->notifications()->first()->read_at);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ListMerchandiseBasketLines::class)->assertSuccessful();

        $this->assertInstanceOf(Carbon::class, $member->fresh()->notifications()->first()->read_at);
    }

    /**
     * @param  array<string, mixed>  $lineAttributes
     * @return array{0: Team, 1: User, 2: MerchandiseBasketLine}
     */
    private function memberWithBasketLine(array $lineAttributes = []): array
    {
        $team = Team::factory()->withShop()->create();
        $member = User::factory()->teamMember($team)->create();
        $item = MerchandiseItem::factory()->for($team)->withImage()->create([
            'title' => $lineAttributes['item_title'] ?? 'Club hoodie',
        ]);
        $line = MerchandiseBasketLine::factory()->forTeamUser($team, $member, $item)->create($lineAttributes);

        return [$team, $member, $line];
    }
}
