<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Enums\MembershipRole;
use App\Enums\ScheduleNudgeTier;
use App\Enums\TentativeTriage;
use App\Filament\Member\Pages\Dashboard;
use App\Mail\BookingInvitationNudgeMail;
use App\Mail\BookingSessionReminderMail;
use App\Mail\CombinedDigestMail;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\InboxNotification;
use App\Models\ManagerAttentionNotification;
use App\Models\User;
use App\Notifications\BookingInvitationNotification;
use App\Notifications\BookingSessionReminderNotification;
use App\Notifications\EmailBouncedNotification;
use App\Support\BookingCatchUp;
use App\Support\BookingMailThread;
use App\Support\CombinedDigest;
use App\Support\MailPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class BookingCatchUpDigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitation_at_fifty_seven_days_does_not_nudge_the_next_day(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(57);
        $this->invite($booking, $member, ageDays: 0);

        $this->travel(1)->days();

        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingOutgoing();
        $this->assertNull($this->attendance($booking, $member)->invitation_nudge_tier);
    }

    public function test_month_tier_fires_when_window_and_age_match(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(20);
        $this->invite($booking, $member, ageDays: 15);
        $booking->loadMissing(['activity', 'venue', 'team']);
        $member->notify(new BookingInvitationNotification($booking));
        $member->notifications()->first()->markReadForDelivery();

        resolve(CombinedDigest::class)->send($member);

        Mail::assertSent(BookingInvitationNudgeMail::class, fn (BookingInvitationNudgeMail $mail): bool => $mail->booking->is($booking)
            && $mail->attendee->is($member)
            && $mail->envelope()->subject === BookingMailThread::subject($booking, __('Reminder'))
            && str_contains($mail->render(), 'Please respond to this booking invitation'));

        $this->assertSame(
            ScheduleNudgeTier::Month,
            $this->attendance($booking, $member)->invitation_nudge_tier,
        );

        $invite = $member->notifications()->where('type', BookingInvitationNotification::class)->first();
        $this->assertInstanceOf(InboxNotification::class, $invite);
        $this->assertNull($invite->read_at);
        $this->assertNull($invite->digest_notified_at);
        $this->assertSame(1, $member->notifications()->where('type', BookingInvitationNotification::class)->count());
    }

    public function test_late_invite_skips_wider_tiers_and_only_sends_week(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(10);
        $this->invite($booking, $member, ageDays: 4);

        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingOutgoing();

        $this->travel(4)->days();
        Mail::fake();
        resolve(CombinedDigest::class)->send($member->fresh());

        Mail::assertSent(BookingInvitationNudgeMail::class);
        $this->assertSame(
            ScheduleNudgeTier::Week,
            $this->attendance($booking, $member)->invitation_nudge_tier,
        );
    }

    public function test_no_nudge_after_week_tier(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(5);
        $this->invite($booking, $member, ageDays: 10, tier: ScheduleNudgeTier::Week);

        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingOutgoing();
    }

    public function test_session_reminder_sends_once_within_a_week(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(5);
        $this->accept($booking, $member);

        resolve(CombinedDigest::class)->send($member);

        Mail::assertSent(BookingSessionReminderMail::class, fn (BookingSessionReminderMail $mail): bool => $mail->booking->is($booking)
            && str_contains($mail->render(), 'You said you can help with this booking'));

        $row = $member->notifications()
            ->where('type', BookingSessionReminderNotification::class)
            ->first();
        $this->assertInstanceOf(InboxNotification::class, $row);
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);

        $this->assertInstanceOf(Carbon::class, $this->attendance($booking, $member)->session_reminded_at);

        Mail::fake();
        resolve(CombinedDigest::class)->send($member->fresh());
        Mail::assertNothingOutgoing();
    }

    public function test_bookings_mail_off_skips_nudges(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        MailPreference::save($member, MailGroup::Bookings, [
            MailChannel::BookingsMail->value => '0',
        ]);

        $booking = $this->futureBooking(20);
        $this->invite($booking, $member, ageDays: 15);

        resolve(CombinedDigest::class)->send($member->fresh());

        Mail::assertNothingOutgoing();
        $this->assertNull($this->attendance($booking, $member)->invitation_nudge_tier);
    }

    public function test_bookings_reminders_off_skips_session_reminders(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        MailPreference::save($member, MailGroup::Bookings, [
            MailChannel::BookingsReminders->value => '0',
        ]);

        $seed = $this->futureBooking(40);
        $this->accept($seed, $member);
        resolve(CombinedDigest::class)->send($member);
        Mail::fake();

        $reminderBooking = $this->futureBooking(5);
        $this->accept($reminderBooking, $member);
        resolve(CombinedDigest::class)->send($member->fresh());

        Mail::assertNotSent(BookingSessionReminderMail::class);
        $this->assertNull($this->attendance($reminderBooking, $member)->session_reminded_at);
    }

    public function test_nudge_plus_inbox_sends_summary_with_dashboard_link(): void
    {
        Mail::fake();

        $member = User::factory()->teamManager()->create();
        $team = $member->managedTeams()->first();
        $bounced = User::factory()->create();
        $team->grant($bounced, MembershipRole::Member);
        $member->notify(new EmailBouncedNotification($bounced));

        $nudgeBooking = $this->futureBooking(20, $team->id);
        $this->invite($nudgeBooking, $member, ageDays: 15);

        // Stamp the team's tentative attention so this case is inbox + nudge only.
        ManagerAttentionNotification::query()->create([
            'user_id' => $member->id,
            'booking_id' => $nudgeBooking->id,
            'triage' => TentativeTriage::Unstaffed,
            'notified_at' => now()->subDay(),
        ]);

        resolve(CombinedDigest::class)->send($member);

        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => $mail->outstanding === 1
            && is_array($mail->invitationNudges)
            && str_contains($mail->invitationNudges[0], $nudgeBooking->activity->name)
            && str_contains($mail->render(), 'Invitations')
            && str_contains($mail->render(), 'You still need to reply to these invitations.')
            && str_contains($mail->render(), 'View invitations')
            && str_contains($mail->render(), Dashboard::getUrl(panel: 'member')));

        $this->assertSame(
            ScheduleNudgeTier::Month,
            $this->attendance($nudgeBooking, $member)->invitation_nudge_tier,
        );
    }

    public function test_send_all_includes_nudge_candidates(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(20);
        $this->invite($booking, $member, ageDays: 15);

        resolve(CombinedDigest::class)->sendAll();

        Mail::assertSent(BookingInvitationNudgeMail::class);
    }

    public function test_due_tier_helper_respects_bands_and_age(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(50);
        $this->invite($booking, $member, ageDays: 1);
        $attendance = $this->attendance($booking, $member);

        $this->assertNull(resolve(BookingCatchUp::class)->dueInvitationTier($attendance, $booking));

        $this->ageAttendance($booking, $member, 30);
        $attendance = $this->attendance($booking, $member);

        $this->assertSame(
            ScheduleNudgeTier::TwoMonths,
            resolve(BookingCatchUp::class)->dueInvitationTier($attendance, $booking),
        );
    }

    public function test_a_fresh_maybe_response_does_not_get_an_immediate_nudge(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking(20);
        $this->invite($booking, $member, ageDays: 20);

        BookingAttendance::query()
            ->where('booking_id', $booking->id)
            ->where('user_id', $member->id)
            ->update([
                'status' => BookingAttendeeStatus::Tentative->value,
                'updated_at' => now(),
            ]);

        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingOutgoing();
        $this->assertNull($this->attendance($booking, $member)->invitation_nudge_tier);
    }

    private function futureBooking(int $daysUntilStart, ?string $teamId = null): Booking
    {
        $start = now()->addDays($daysUntilStart)->seconds(0);

        return Booking::factory()->create([
            ...($teamId !== null ? ['team_id' => $teamId] : []),
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(2),
        ]);
    }

    private function invite(
        Booking $booking,
        User $user,
        int $ageDays = 0,
        ?ScheduleNudgeTier $tier = null,
    ): void {
        $booking->attendees()->attach($user->id, [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
            'invitation_nudge_tier' => $tier?->value,
        ]);

        $this->ageAttendance($booking, $user, $ageDays);
    }

    private function accept(Booking $booking, User $user): void
    {
        $booking->attendees()->attach($user->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
        ]);

        $this->ageAttendance($booking, $user, 14);
    }

    private function ageAttendance(Booking $booking, User $user, int $ageDays): void
    {
        BookingAttendance::query()
            ->where('booking_id', $booking->id)
            ->where('user_id', $user->id)
            ->update([
                'created_at' => now()->subDays($ageDays),
                'updated_at' => now()->subDays($ageDays),
            ]);
    }

    private function attendance(Booking $booking, User $user): BookingAttendance
    {
        return BookingAttendance::query()
            ->where('booking_id', $booking->id)
            ->where('user_id', $user->id)
            ->firstOrFail();
    }
}
