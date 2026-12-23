<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\DeleteUserAction;
use App\Actions\ResendBookingIcsAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\InboundMailOutcome;
use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Enums\MembershipRole;
use App\Events\BookingChanged;
use App\Events\BookingInvite;
use App\Filament\Admin\Resources\Teams\TeamResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Teams\Resources\Keys\KeyResource;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Jobs\SendBookingNotification;
use App\Mail\BookingIcsRefreshMail;
use App\Mail\BookingInviteMail;
use App\Mail\CombinedDigestMail;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\InboundMail;
use App\Models\InboxNotification;
use App\Models\Key;
use App\Models\RotaSnapshot;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\BookingHeldNotification;
use App\Notifications\BookingInvitationNotification;
use App\Notifications\EmailBouncedNotification;
use App\Notifications\InboundReviewNotification;
use App\Notifications\KeyHolderLeavingNotification;
use App\Notifications\KeyPassedToNotification;
use App\Notifications\LastManagerLeavingNotification;
use App\Notifications\TeamInvitationDeclinedNotification;
use App\Notifications\TeamInvitationNotification;
use App\Support\CombinedDigest;
use App\Support\InboundReviewNudge;
use App\Support\MailPreference;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class InboxDigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_digest_is_scheduled_daily_without_overlapping(): void
    {
        $event = collect(resolve(Schedule::class)->events())
            ->first(fn (object $event): bool => str_contains((string) $event->description, 'SendCombinedDigest'));

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_a_single_outstanding_item_emails_the_existing_mail_and_leaves_it_unread(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->create(['name' => 'Bounced Member']);
        $manager->managedTeams()->first()->grant($member, MembershipRole::Member);

        $manager->notify(new EmailBouncedNotification($member));

        resolve(CombinedDigest::class)->send($manager);

        $mailer = resolve(Factory::class)->mailer();
        $this->assertInstanceOf(Mailer::class, $mailer);
        $transport = $mailer->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $sent = $transport->messages();
        $this->assertCount(1, $sent);
        $sentMessage = $sent->first();
        $this->assertInstanceOf(SentMessage::class, $sentMessage);
        $message = $sentMessage->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);
        $this->assertStringContainsString('Email delivery failed', $message->getSubject());
        $html = $message->getHtmlBody();
        $this->assertIsString($html);
        $this->assertStringContainsString('Bounced Member', $html);

        $row = $manager->notifications()->first();
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
        $this->assertNotNull($row->outbound_message_id);
    }

    public function test_a_single_notice_without_a_mail_version_is_not_replayed_or_marked_delivered(): void
    {
        Mail::fake();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->forTeam($member->teams()->firstOrFail())->create();
        $member->notify(new BookingHeldNotification($booking, 'Booking changed'));
        $row = $member->notifications()->sole();
        $data = $row->data;
        unset($data['in_app_only']);
        $row->forceFill(['data' => $data])->save();

        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingOutgoing();
        $row->refresh();
        $this->assertNull($row->read_at);
        $this->assertNull($row->digest_notified_at);
    }

    public function test_a_row_read_before_the_run_is_left_out_and_a_second_empty_run_sends_nothing(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->create();
        $manager->managedTeams()->first()->grant($member, MembershipRole::Member);
        $manager->notify(new EmailBouncedNotification($member));
        $manager->notifications()->first()->markReadForDelivery();

        resolve(CombinedDigest::class)->sendAll();

        Mail::assertNothingOutgoing();

        Mail::fake();
        resolve(CombinedDigest::class)->sendAll();

        Mail::assertNothingOutgoing();
    }

    public function test_several_outstanding_items_send_a_summary_that_does_not_mark_them_read(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $members = collect(range(1, 3))->map(function () use ($team): User {
            $member = User::factory()->create();
            $team->grant($member, MembershipRole::Member);

            return $member;
        });

        foreach ($members as $member) {
            $manager->notify(new EmailBouncedNotification($member));
        }

        $manager->notifications()->reorder()->oldest()->first()->forceFill(['digest_notified_at' => now()])->save();

        resolve(CombinedDigest::class)->send($manager);

        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => $mail->outstanding === 2
            && $mail->unreadRemainder === 1
            && $mail->rota === null
            && str_contains($mail->render(), 'You have 2 new notifications')
            && str_contains($mail->render(), '1 unread notification from earlier'));

        $manager->notifications()->each(function ($row): void {
            $this->assertNull($row->read_at);
        });
        $this->assertSame(0, $manager->notifications()->whereNull('digest_notified_at')->count());
    }

    public function test_a_rota_change_without_emailable_inbox_rows_sends_only_the_rota(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $this->accept($booking, $member);

        resolve(CombinedDigest::class)->send($member);
        Mail::assertNothingOutgoing();

        $added = Booking::factory()->create(['team_id' => $booking->team_id]);
        $this->accept($added, $member);

        Mail::fake();
        resolve(CombinedDigest::class)->send($member);

        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => $mail->outstanding === null
            && $mail->unreadRemainder === 0
            && $mail->team?->is($added->team)
            && $mail->envelope()->isFrom($added->team->mailFromAddress())
            && str_contains($mail->envelope()->subject, 'Your rota')
            && is_array($mail->rota)
            && in_array($added->scheduleLabel(), $mail->rota['additions'], true)
            && str_contains($mail->render(), $added->scheduleLabel())
            && ! str_contains($mail->render(), 'new notification'));
    }

    public function test_turning_the_digest_off_advances_the_snapshot_without_emailing_a_backlog(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        MailPreference::save($member, MailGroup::Bookings, [
            MailChannel::BookingsDigest->value => '0',
        ]);

        $booking = Booking::factory()->create();
        $this->accept($booking, $member);
        resolve(CombinedDigest::class)->send($member);

        $added = Booking::factory()->create(['team_id' => $booking->team_id]);
        $this->accept($added, $member);
        resolve(CombinedDigest::class)->send($member);

        MailPreference::save($member->fresh(), MailGroup::Bookings, [
            MailChannel::BookingsDigest->value => '1',
        ]);

        Mail::fake();
        resolve(CombinedDigest::class)->send($member->fresh());

        Mail::assertNothingOutgoing();
    }

    public function test_a_cancelled_booking_is_listed_under_rota_removals(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $this->accept($booking, $member);

        resolve(CombinedDigest::class)->send($member);
        Mail::assertNothingOutgoing();

        $booking->forceFill(['status' => BookingStatus::Cancelled])->save();

        Mail::fake();
        resolve(CombinedDigest::class)->send($member);

        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => is_array($mail->rota)
            && in_array($booking->scheduleLabel(), $mail->rota['removals'], true)
            && ! in_array($booking->scheduleLabel(), $mail->rota['remaining'], true)
            && str_contains($mail->render(), 'Removed')
            && str_contains($mail->render(), $booking->scheduleLabel()));
    }

    public function test_a_past_booking_dropping_off_the_rota_does_not_send_a_removal(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $start = now()->subDay()->setTime(9, 0);
        $booking = Booking::factory()->create([
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(2),
        ]);
        $this->accept($booking, $member);

        // Seed a snapshot as if the booking was still upcoming at the last digest.
        resolve(CombinedDigest::class)->send($member);
        Mail::assertNothingOutgoing();

        // Force the prior snapshot to still include this now-past booking.
        RotaSnapshot::query()->updateOrCreate(
            ['user_id' => $member->id],
            ['entries' => [
                (string) $booking->id => [
                    'label' => $booking->scheduleLabel(),
                    'team_id' => (string) $booking->team_id,
                ],
            ]],
        );

        Mail::fake();
        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingOutgoing();
    }

    public function test_accepting_a_past_booking_via_rollcall_does_not_add_it_to_the_rota_digest(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $other = Booking::factory()->create();
        $this->accept($other, $member);

        resolve(CombinedDigest::class)->send($member);
        Mail::assertNothingOutgoing();

        $start = now()->subHours(3);
        $past = Booking::factory()->create([
            'team_id' => $other->team_id,
            'start_at' => $start,
            'end_at' => $start->copy()->addHour(),
        ]);
        $this->accept($past, $member);

        Mail::fake();
        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingOutgoing();
    }

    public function test_a_preference_off_row_is_stored_and_does_not_send_on_its_own(): void
    {
        Mail::fake();

        $receiver = User::factory()->teamMember()->create();
        $ring = Key::factory()->create();
        $holder = User::factory()->create();

        MailPreference::save($receiver, MailGroup::Keys, [
            MailChannel::KeysMail->value => '0',
        ]);

        $receiver->notify(new KeyPassedToNotification($ring, $holder));

        $row = $receiver->notifications()->first();
        $this->assertInstanceOf(InboxNotification::class, $row);

        resolve(CombinedDigest::class)->send($receiver);

        Mail::assertNothingOutgoing();
        $this->assertNull($row->fresh()->read_at);
        $this->assertNull($row->fresh()->digest_notified_at);
    }

    public function test_a_blocked_booking_invite_is_an_inbox_row_without_an_ics_mail(): void
    {
        [$booking, $attendee] = $this->invitedBooking();

        MailPreference::save($attendee, MailGroup::Bookings, [
            MailChannel::BookingsMail->value => '0',
        ], $booking);

        Queue::fake();
        Mail::fake();

        event(new BookingInvite($booking, $attendee->fresh()));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertNotSent(BookingInviteMail::class);

        $row = $attendee->notifications()->where('type', BookingInvitationNotification::class)->first();
        $this->assertInstanceOf(InboxNotification::class, $row);
        $this->assertTrue($row->data['in_app_only']);
        $this->assertStringContainsString($booking->activity->name, $row->data['title']);
        $this->assertStringStartsWith('You’re invited to ', $row->data['title']);
        $this->assertContains('booking_respond', $row->data['actions']);
    }

    public function test_a_blocked_calendar_refresh_writes_an_inbox_row_and_sends_no_ics(): void
    {
        Mail::fake();

        $attendee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $this->accept($booking, $attendee);

        MailPreference::save($attendee, MailGroup::Bookings, [
            MailChannel::BookingsMail->value => '0',
        ], $booking);

        resolve(ResendBookingIcsAction::class)($booking, $attendee);

        Mail::assertNothingOutgoing();
        $this->assertTrue($attendee->notifications()->where('type', BookingHeldNotification::class)->exists());
    }

    public function test_a_forced_calendar_refresh_sends_ics_when_mail_is_off(): void
    {
        Mail::fake();

        $attendee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $this->accept($booking, $attendee);

        MailPreference::save($attendee, MailGroup::Bookings, [
            MailChannel::BookingsMail->value => '0',
        ], $booking);

        resolve(ResendBookingIcsAction::class)($booking, $attendee, force: true);

        Mail::assertQueued(BookingIcsRefreshMail::class);
        $this->assertFalse($attendee->notifications()->where('type', BookingHeldNotification::class)->exists());
    }

    public function test_an_allowed_invite_still_sends_immediately(): void
    {
        [$booking, $attendee] = $this->invitedBooking();

        Queue::fake();
        Mail::fake();

        event(new BookingInvite($booking, $attendee->fresh()));

        $this->assertTrue($attendee->fresh()->notifications()->where('type', BookingInvitationNotification::class)->exists());

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingInviteMail::class, fn (BookingInviteMail $mail): bool => $mail->hasTo($attendee->email));
        $this->assertFalse($attendee->notifications()->where('type', BookingHeldNotification::class)->exists());
        $invite = $attendee->notifications()->where('type', BookingInvitationNotification::class)->first();
        $this->assertInstanceOf(InboxNotification::class, $invite);
        $this->assertNull($invite->read_at);
        $this->assertInstanceOf(Carbon::class, $invite->digest_notified_at);
    }

    public function test_booking_updates_collapse_to_one_unread_inbox_row(): void
    {
        [$booking, $attendee] = $this->invitedBooking();
        $booking->attendees()->updateExistingPivot($attendee->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'session_reminded_at' => now(),
        ]);
        $actor = User::factory()->teamManager($booking->team)->create();

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking->fresh(), $actor, ['venue_id' => null]));
        event(new BookingChanged($booking->fresh(), $actor, ['start_at' => null]));

        $this->assertSame(
            1,
            $attendee->fresh()->notifications()->where('type', BookingHeldNotification::class)->whereNull('read_at')->count(),
        );

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        $this->assertSame(
            1,
            $attendee->fresh()->notifications()->where('type', BookingHeldNotification::class)->count(),
        );
        $row = $attendee->notifications()->where('type', BookingHeldNotification::class)->first();
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
    }

    public function test_an_invitation_stays_on_immediate_mail(): void
    {
        $invitation = TeamInvitation::factory()->create();
        $notification = new TeamInvitationNotification($invitation);

        $this->assertSame(['mail'], $notification->via($invitation->user));
    }

    public function test_a_correlated_bounce_clears_the_read_markers(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->create();
        $manager->managedTeams()->first()->grant($member, MembershipRole::Member);
        $manager->notify(new EmailBouncedNotification($member));

        Mail::fake();
        resolve(CombinedDigest::class)->send($manager);

        $row = $manager->notifications()->first();
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
        $this->assertInstanceOf(InboxNotification::class, $row);
        $row->releaseAfterBounce();
        $row->refresh();

        $this->assertNull($row->read_at);
        $this->assertNull($row->digest_notified_at);
    }

    public function test_last_manager_leaving_links_to_teams_with_no_manager(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $manager = User::factory()->teamManager()->create(['name' => 'Last Manager']);
        $team = $manager->managedTeams()->first();

        resolve(DeleteUserAction::class)->delete($manager, $manager, 'password');

        $row = $admin->notifications()->where('type', LastManagerLeavingNotification::class)->first();

        $this->assertInstanceOf(InboxNotification::class, $row);
        $this->assertStringContainsString('Last Manager', $row->data['title']);
        $this->assertStringContainsString($team->name, $row->data['title']);
        $this->assertSame(TeamResource::getUrl('index', [
            'filters' => [
                'managers.id' => ['value' => '__empty'],
            ],
        ], panel: 'admin'), $row->data['url']);
    }

    public function test_key_holder_leaving_links_each_team_to_that_holder(): void
    {
        $first = Team::factory()->create();
        $second = Team::factory()->create();
        $manager = User::factory()->teamManager($first)->create();
        $second->grant($manager, MembershipRole::Manager);
        $holder = User::factory()->teamMember($first)->create(['name' => 'Key Holder']);
        $second->grant($holder, MembershipRole::Member);
        Key::factory()->heldBy($holder)->create(['name' => 'Store keys']);

        resolve(DeleteUserAction::class)->delete($holder, $holder, 'password');

        $rows = $manager->notifications()->where('type', KeyHolderLeavingNotification::class)->get();

        $this->assertCount(2, $rows);

        $urls = $rows->map(fn ($row) => $row->data['url'])->all();

        $this->assertContains(KeyResource::getUrl('index', [
            'filters' => [
                'holder_id' => ['value' => $holder->id],
            ],
        ], panel: 'teams', tenant: $first), $urls);
        $this->assertContains(KeyResource::getUrl('index', [
            'filters' => [
                'holder_id' => ['value' => $holder->id],
            ],
        ], panel: 'teams', tenant: $second), $urls);
        $this->assertStringContainsString('Store keys', $rows->first()->data['body']);
        $this->assertStringContainsString('Key Holder', $rows->first()->data['title']);
    }

    public function test_a_declined_team_invitation_links_to_the_placeholder_member(): void
    {
        $invitation = TeamInvitation::factory()->declined()->create();
        $manager = User::factory()->teamManager($invitation->team)->create();

        $manager->notify(new TeamInvitationDeclinedNotification($invitation));

        $row = $manager->notifications()->first();

        $this->assertSame(
            MemberResource::getUrl('view', ['record' => $invitation->user], panel: 'teams', tenant: $invitation->team),
            $row->data['url'],
        );
        $this->assertStringContainsString($invitation->user->name, $row->data['title']);
    }

    public function test_a_declined_site_invitation_links_to_the_admin_user(): void
    {
        $invitation = TeamInvitation::factory()->siteAccess()->declined()->create();
        $admin = User::factory()->systemAdmin()->create();

        $admin->notify(new TeamInvitationDeclinedNotification($invitation));

        $row = $admin->notifications()->first();

        $this->assertSame(
            UserResource::getUrl('view', ['record' => $invitation->user], panel: 'admin'),
            $row->data['url'],
        );
        $this->assertStringContainsString('system administrator', $row->data['title']);
    }

    public function test_unhandled_inbound_mail_coalesces_one_nudge_and_stays_quiet_until_a_newer_message(): void
    {
        Mail::fake();

        $admin = User::factory()->systemAdmin()->create();
        $other = User::factory()->create(['is_system_admin' => true, 'suspended' => true]);
        InboundMail::factory()->create();

        resolve(InboundReviewNudge::class)->record();
        resolve(InboundReviewNudge::class)->record();

        $this->assertSame(1, $admin->notifications()->where('type', InboundReviewNotification::class)->count());
        $this->assertSame(0, $other->notifications()->count());
        $this->assertStringContainsString('1 message needs review', $admin->notifications()->first()->data['title']);

        InboundMail::factory()->create();
        resolve(InboundReviewNudge::class)->record();

        $this->assertSame(1, $admin->notifications()->count());
        $this->assertStringContainsString('2 messages need review', $admin->notifications()->first()->data['title']);

        resolve(CombinedDigest::class)->send($admin);

        $afterDigest = $admin->notifications()->first();
        $this->assertNull($afterDigest->read_at);
        $this->assertInstanceOf(Carbon::class, $afterDigest->digest_notified_at);

        resolve(InboundReviewNudge::class)->record();
        $this->assertSame(1, $admin->notifications()->count());

        InboundMail::factory()->create(['outcome' => InboundMailOutcome::Failed]);
        resolve(InboundReviewNudge::class)->record();

        $this->assertSame(1, $admin->notifications()->count());
        $reopened = $admin->notifications()->first();
        $this->assertNull($reopened->digest_notified_at);
        $this->assertStringContainsString(
            '3 messages need review',
            $reopened->data['title'],
        );
    }

    private function accept(Booking $booking, User $user): void
    {
        $booking->attendees()->attach($user->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
            // Avoid US-16 session reminders interfering with rota-only digest assertions.
            'session_reminded_at' => now(),
        ]);
    }

    /**
     * @return array{0: Booking, 1: User}
     */
    private function invitedBooking(): array
    {
        $attendee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $booking->attendees()->attach($attendee->id, [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
        ]);

        return [$booking, $attendee];
    }
}
