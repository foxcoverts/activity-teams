<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Enums\MerchandiseOrderStatus;
use App\Mail\CombinedDigestMail;
use App\Models\InboxNotification;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Notifications\MerchandiseOrderAmountDueChangedNotification;
use App\Notifications\MerchandiseOrderDeclinedNotification;
use App\Notifications\MerchandiseOrderSubmittedNotification;
use App\Support\CombinedDigest;
use App\Support\MailPreference;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class MerchandiseShopDigestMailTest extends TestCase
{
    use RefreshDatabase;

    private function onlySentEmail(): Email
    {
        $transport = resolve(Factory::class)->mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $sent = $transport->messages();
        $this->assertCount(1, $sent);
        $message = $sent->sole()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);

        return $message;
    }

    public function test_manager_new_order_notice_is_emailed_by_sole_digest(): void
    {
        $team = Team::factory()->withShop()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create(['name' => 'Alex Member']);
        $order = MerchandiseOrder::factory()->for($team)->for($member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);

        $manager->notify(new MerchandiseOrderSubmittedNotification($order));

        $row = $manager->notifications()->first();
        $this->assertTrue((bool) $row->data['always_emailable']);
        $this->assertFalse((bool) $row->data['in_app_only']);
        $this->assertNull($row->data['mail_channel']);

        resolve(CombinedDigest::class)->send($manager);

        $message = $this->onlySentEmail();
        $this->assertStringContainsString('New shop order', $message->getSubject());
        $html = $message->getHtmlBody();
        $this->assertIsString($html);
        $this->assertStringContainsString('Alex Member', $html);
        $this->assertInstanceOf(InboxNotification::class, $row);
        $row->refresh();
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
    }

    public function test_manager_amount_due_notice_is_always_emailable(): void
    {
        $team = Team::factory()->withShop()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $order = MerchandiseOrder::factory()->for($team)->for($member)->create([
            'status' => MerchandiseOrderStatus::Accepted,
            'amount_due' => '10.00',
        ]);

        $manager->notify(new MerchandiseOrderAmountDueChangedNotification($order));

        $row = $manager->notifications()->first();
        $this->assertTrue((bool) $row->data['always_emailable']);
        $this->assertFalse((bool) $row->data['in_app_only']);
        $this->assertNull($row->data['mail_channel']);
    }

    public function test_member_declined_order_notice_is_emailed_by_sole_digest(): void
    {
        $team = Team::factory()->withShop()->create();
        $member = User::factory()->teamMember($team)->create();
        $order = MerchandiseOrder::factory()->for($team)->for($member)->create([
            'status' => MerchandiseOrderStatus::Declined,
            'decline_reason' => 'Wrong size run',
            'declined_at' => now(),
        ]);

        $member->notify(new MerchandiseOrderDeclinedNotification($order));

        $row = $member->notifications()->first();
        $this->assertSame(MailChannel::ShopMail->value, $row->data['mail_channel']);
        $this->assertFalse((bool) $row->data['in_app_only']);

        resolve(CombinedDigest::class)->send($member);

        $message = $this->onlySentEmail();
        $this->assertStringContainsString('Shop order needs a few changes', $message->getSubject());
        $html = $message->getHtmlBody();
        $this->assertIsString($html);
        $this->assertStringContainsString('Wrong size run', $html);
    }

    public function test_manager_shop_notices_still_email_when_shop_mail_is_opted_out(): void
    {
        $team = Team::factory()->withShop()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $order = MerchandiseOrder::factory()->for($team)->for($member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);

        MailPreference::save($manager, MailGroup::Shop, [
            MailChannel::ShopMail->value => '0',
        ]);

        $manager->notify(new MerchandiseOrderSubmittedNotification($order));
        resolve(CombinedDigest::class)->send($manager);

        $this->assertStringContainsString('New shop order', $this->onlySentEmail()->getSubject());
    }

    public function test_two_manager_shop_notices_send_combined_digest_not_focused_mail(): void
    {
        Mail::fake();

        $team = Team::factory()->withShop()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $first = MerchandiseOrder::factory()->for($team)->for($member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);
        $second = MerchandiseOrder::factory()->for($team)->for($member)->create([
            'status' => MerchandiseOrderStatus::Submitted,
            'submitted_at' => now(),
        ]);

        $manager->notify(new MerchandiseOrderSubmittedNotification($first));
        $manager->notify(new MerchandiseOrderSubmittedNotification($second));

        resolve(CombinedDigest::class)->send($manager);

        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => $mail->hasTo($manager->email)
            && $mail->outstanding === 2
            && str_contains($mail->render(), 'new notification'));
    }
}
