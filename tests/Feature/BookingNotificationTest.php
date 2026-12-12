<?php

namespace Tests\Feature;

use App\Actions\UpdateBookingStatusAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Events\BookingCancelled;
use App\Events\BookingChanged;
use App\Events\BookingConfirmed;
use App\Events\BookingInvite;
use App\Events\BookingRestored;
use App\Filament\Member\Resources\Bookings\BookingResource as MemberBookingResource;
use App\Jobs\SendBookingNotification;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingChangedMail;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingInviteMail;
use App\Mail\LeadNeededMail;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Models\Venue;
use App\Support\BookingMailThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BookingNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_mail_puts_the_subject_on_the_envelope(): void
    {
        // Keep the fixed subject date in the future so accepted copy stays
        // "You said you can help." rather than the past "You said you helped."
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/London'));

        [$booking, $attendee] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted, [
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 11:00:00',
            'timezone' => 'Europe/London',
        ]);

        $updated = new BookingChangedMail($booking, $attendee);
        $confirmed = new BookingConfirmedMail($booking, $attendee);
        $cancelled = new BookingCancelledMail($booking, $attendee, 'Weather');
        $invite = new BookingInviteMail($booking, $attendee);

        $updated->assertHasSubject(BookingMailThread::subject($booking, 'Updated'));
        $confirmed->assertHasSubject(BookingMailThread::subject($booking, 'Confirmed'));
        $cancelled->assertHasSubject(BookingMailThread::subject($booking, 'Cancelled'));
        $invite->assertHasSubject(BookingMailThread::subject($booking, 'Invitation'));

        $this->assertStringContainsString($booking->activity->name, $updated->envelope()->subject);
        $this->assertStringContainsString($booking->venue->name, $updated->envelope()->subject);
        $this->assertStringContainsString('Tue 1 Dec 2026 09:00', $updated->envelope()->subject);
        $this->assertStringNotContainsString('11:00', $updated->envelope()->subject);
        $this->assertNotSame($updated->envelope()->subject, $confirmed->envelope()->subject);

        $other = Booking::factory()->create([
            'start_at' => '2026-12-02 10:00:00',
            'end_at' => '2026-12-02 12:00:00',
            'timezone' => 'Europe/London',
        ]);

        $this->assertNotSame(
            $updated->envelope()->subject,
            (new BookingChangedMail($other, $attendee))->envelope()->subject,
        );

        $reference = '<'.BookingMailThread::reference($booking).'>';

        $this->assertSame($reference, $updated->headers()->referencesString());
        $this->assertSame($reference, $invite->headers()->referencesString());

        $leadNeeded = new LeadNeededMail($booking, $attendee);
        $leadNeeded->assertHasSubject(BookingMailThread::subject($booking, 'Lead needed'));
        $this->assertSame($reference, $leadNeeded->headers()->referencesString());
        $this->assertNotSame($updated->envelope()->subject, $leadNeeded->envelope()->subject);
        $this->assertNull($updated->headers()->messageId);
        $this->assertArrayNotHasKey('In-Reply-To', $updated->headers()->text);
        $this->assertNotSame($booking->uid, BookingMailThread::reference($booking));

        $booking->sequence++;

        $this->assertNotSame($reference, '<'.BookingMailThread::reference($booking).'>');

        $html = $updated->render();
        $respondUrl = route('respond', [$booking, $attendee, 'invite' => $booking->attendees()->find($attendee)->attendance->token]);

        $this->assertStringContainsString('Booking updated', $html);
        $this->assertStringContainsString('You said you can help.', $html);
        $this->assertStringContainsString('#f0f9ff', $html);
        $this->assertStringContainsString('View response', $html);
        $this->assertStringContainsString($respondUrl, $html);
        $this->assertStringNotContainsString('choice=', $html);
        $this->assertStringNotContainsString('Change response', $html);
        $this->assertStringNotContainsString('/bookings/'.$booking->id, $html);
        $this->assertStringNotContainsString('Respond', $html);
        $this->assertStringContainsString('Weather', $cancelled->render());
    }

    public function test_unanswered_update_offers_yes_maybe_and_no(): void
    {
        [$booking, $attendee] = $this->bookingWithAttendee();
        $token = $booking->attendees()->find($attendee)->attendance->token;

        $html = (new BookingChangedMail($booking, $attendee))->render();

        $this->assertStringContainsString('Can you attend this event?', $html);
        $this->assertStringContainsString('Yes', $html);
        $this->assertStringContainsString('Maybe', $html);
        $this->assertStringContainsString('No', $html);
        $this->assertStringContainsString('#48bb78', $html);
        $this->assertStringContainsString('#e53e3e', $html);
        $this->assertStringContainsString('#2d3748', $html);
        $this->assertStringContainsString(e(route('respond', [$booking, $attendee, 'invite' => $token, 'choice' => 'accepted'])), $html);
        $this->assertStringContainsString(e(route('respond', [$booking, $attendee, 'invite' => $token, 'choice' => 'tentative'])), $html);
        $this->assertStringContainsString(e(route('respond', [$booking, $attendee, 'invite' => $token, 'choice' => 'declined'])), $html);
        $this->assertStringNotContainsString('You have not responded', $html);
        $this->assertStringNotContainsString('You said', $html);
        $this->assertStringNotContainsString('#f0f9ff', $html);
        $this->assertStringNotContainsString('View response', $html);
        $this->assertStringNotContainsString('>Respond<', $html);
        $this->assertStringNotContainsString('/bookings/'.$booking->id, $html);
    }

    public function test_maybe_update_asks_them_to_change_their_response(): void
    {
        [$booking, $attendee] = $this->bookingWithAttendee(BookingAttendeeStatus::Tentative);

        $html = (new BookingChangedMail($booking, $attendee))->render();

        $this->assertStringContainsString('You said maybe.', $html);
        $this->assertStringNotContainsString('Please update your response.', $html);
        $this->assertStringContainsString('Can you attend this event?', $html);
        $this->assertStringContainsString('choice=accepted', $html);
        $this->assertStringNotContainsString('View response', $html);
    }

    public function test_past_booking_update_links_to_the_booking_instead_of_respond(): void
    {
        [$booking, $attendee] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted, [
            'start_at' => now()->subHours(3),
            'end_at' => now()->subHour(),
        ]);

        $html = (new BookingChangedMail($booking, $attendee))->render();
        $bookingUrl = MemberBookingResource::viewUrl($booking);

        $this->assertStringContainsString('View booking', $html);
        $this->assertStringContainsString($bookingUrl, $html);
        $this->assertStringNotContainsString('View response', $html);
        $this->assertStringNotContainsString('choice=', $html);
        $this->assertStringNotContainsString('Change response', $html);
    }

    public function test_update_without_an_attendance_token_links_to_the_booking(): void
    {
        [$booking, $attendee] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted);

        DB::table('booking_user')
            ->where('booking_id', $booking->getKey())
            ->where('user_id', $attendee->getKey())
            ->update(['token' => null]);

        $html = (new BookingChangedMail($booking->fresh(), $attendee))->render();
        $bookingUrl = MemberBookingResource::viewUrl($booking);

        $this->assertStringContainsString('View booking', $html);
        $this->assertStringContainsString($bookingUrl, $html);
        $this->assertStringNotContainsString('View response', $html);
        $this->assertStringNotContainsString('choice=', $html);
    }

    public function test_blank_audience_is_omitted_from_booking_update_mail(): void
    {
        [$booking, $attendee] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted);
        $booking->forceFill(['audience_id' => null])->saveQuietly();

        $html = (new BookingChangedMail($booking->fresh(['activity', 'audience', 'venue', 'team']), $attendee))->render();

        $this->assertStringNotContainsString('Audience:', $html);
        $this->assertStringContainsString('View response', $html);
    }

    public function test_an_update_followed_by_confirmation_sends_one_email(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee();

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking, $actor));
        $booking->status = BookingStatus::Confirmed;
        $booking->save();
        event(new BookingConfirmed($booking->fresh(), $actor));

        $jobs = Queue::pushed(SendBookingNotification::class);
        $this->assertCount(2, $jobs);

        foreach ($jobs as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingConfirmedMail::class, 1);
        Mail::assertNotSent(BookingChangedMail::class);
    }

    public function test_actor_on_the_guest_list_does_not_get_update_mail_without_a_calendar_channel(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted);
        $booking->attendees()->attach($actor->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
        ]);

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking->fresh(['attendees']), $actor, ['notes' => 'Bring helmets']));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, fn (BookingChangedMail $mail): bool => $mail->hasTo($attendee->email));
        Mail::assertNotSent(BookingChangedMail::class, fn (BookingChangedMail $mail): bool => $mail->hasTo($actor->email));
        $this->assertSame(0, $actor->fresh()->unreadNotifications()->count());
    }

    public function test_actor_on_the_guest_list_still_gets_update_mail_when_calendar_channel_is_open(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted);
        $booking->attendees()->attach($actor->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        $booking->markCalendarChannel($actor);

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking->fresh(['attendees']), $actor, ['notes' => 'Bring helmets']));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, fn (BookingChangedMail $mail): bool => $mail->hasTo($actor->email));
        Mail::assertSent(BookingChangedMail::class, fn (BookingChangedMail $mail): bool => $mail->hasTo($attendee->email));
        $this->assertSame(0, $actor->fresh()->unreadNotifications()->count());
    }

    public function test_restoring_a_booking_sends_an_update_to_people_already_on_it(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee(BookingAttendeeStatus::NeedsAction, [
            'status' => BookingStatus::Tentative,
        ]);

        Queue::fake();
        Mail::fake();

        event(new BookingRestored($booking, $actor));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($attendee): bool {
            return $mail->hasTo($attendee->email)
                && $mail->envelope()->subject === BookingMailThread::subject($mail->booking, 'Updated');
        });
        Mail::assertNotSent(BookingInviteMail::class);
    }

    public function test_an_invite_in_the_same_window_as_an_update_stays_a_plain_invitation(): void
    {
        [$booking, $existing, $actor] = $this->bookingWithAttendee();
        $invitee = User::factory()->teamMember()->create();

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking, $actor, ['start_at' => $booking->start_at]));
        $booking->attendees()->attach($invitee->id, [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        event(new BookingInvite($booking->fresh(['attendees']), $invitee));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingInviteMail::class, function (BookingInviteMail $mail) use ($invitee): bool {
            return $mail->hasTo($invitee->email);
        });
        Mail::assertNotSent(BookingChangedMail::class, fn (BookingChangedMail $mail): bool => $mail->hasTo($invitee->email));
        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($existing): bool {
            return $mail->hasTo($existing->email);
        });
    }

    public function test_editing_before_anyone_is_invited_still_sends_a_plain_invitation(): void
    {
        $actor = User::factory()->teamManager()->create();
        $invitee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking, $actor, ['start_at' => $booking->start_at]));
        $booking->attendees()->attach($invitee->id, [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        event(new BookingInvite($booking->fresh(['attendees']), $invitee));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingInviteMail::class, 1);
        Mail::assertSent(BookingInviteMail::class, fn (BookingInviteMail $mail): bool => $mail->hasTo($invitee->email));
        Mail::assertNotSent(BookingChangedMail::class);
    }

    public function test_cancellation_replaces_a_pending_update(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee();

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking, $actor));
        $booking->status = BookingStatus::Cancelled;
        $booking->save();
        event(new BookingCancelled($booking->fresh(), $actor, 'Weather'));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingCancelledMail::class, function (BookingCancelledMail $mail) use ($attendee): bool {
            return $mail->hasTo($attendee->email)
                && str_contains($mail->render(), 'Weather')
                && ! str_contains($mail->render(), 'Change response');
        });
        Mail::assertNotSent(BookingChangedMail::class);
    }

    public function test_a_venue_and_start_time_change_marks_time_and_leaves_date_unmarked(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee(BookingAttendeeStatus::NeedsAction, [
            'start_at' => '2026-10-17 08:00:00',
            'end_at' => '2026-10-17 10:00:00',
            'timezone' => 'Europe/London',
        ]);
        $booking->venue_id = Venue::factory()->create()->id;
        $booking->start_at = '2026-10-17 09:00:00';
        $booking->save();

        Queue::fake();
        Mail::fake();

        app(UpdateBookingStatusAction::class)($booking->refresh(), $actor);

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($attendee): bool {
            $html = $mail->render();

            return $mail->hasTo($attendee->email)
                && str_contains($html, 'This booking has been updated')
                && str_contains($html, 'Venue and Time')
                && str_contains($this->mailLine($html, 'Venue'), '(changed)')
                && str_contains($this->mailLine($html, 'Time'), '(changed)')
                && ! str_contains($this->mailLine($html, 'Date'), '(changed)')
                && ! str_contains($this->mailLine($html, 'Activity'), '(changed)');
        });
    }

    public function test_confirming_a_booking_names_a_new_lead_instructor(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee();
        $lead = User::factory()->create(['name' => 'Casey Lead']);
        $booking->status = BookingStatus::Confirmed;
        $booking->lead_instructor_id = $lead->id;
        $booking->save();

        Queue::fake();
        Mail::fake();

        event(new BookingConfirmed($booking, $actor, $booking->getChanges()));

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail): bool {
            $html = $mail->render();

            return str_contains($html, 'A booking has been confirmed.')
                && str_contains($html, 'Lead instructor and Status')
                && str_contains($this->mailLine($html, 'Lead instructor'), 'Casey Lead')
                && str_contains($this->mailLine($html, 'Lead instructor'), '(changed)')
                && ! str_contains($html, 'This booking has been updated');
        });
        Mail::assertNotSent(BookingChangedMail::class);
    }

    public function test_the_confirmed_lead_is_told_they_hold_responsibility(): void
    {
        [$booking, $other, $actor] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted);
        $lead = User::factory()->create(['name' => 'Casey Lead']);
        $booking->attendees()->attach($lead->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        $booking->lead_instructor_notes = 'Bring helmets';
        $booking->save();

        Queue::fake();
        Mail::fake();

        app(UpdateBookingStatusAction::class)->confirm($booking->fresh(), $actor, $lead->id, []);

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($lead, $booking): bool {
            $html = $mail->render();

            return $mail->hasTo($lead->email)
                && $mail->envelope()->subject === BookingMailThread::subject($booking->fresh(), 'Confirmed')
                && str_contains($html, 'Booking confirmed')
                && str_contains($html, 'A booking has been confirmed.')
                && str_contains($html, 'You are the lead instructor')
                && str_contains($html, 'You have been given lead-instructor responsibility for this booking.')
                && str_contains($html, 'Bring helmets')
                && str_contains($html, 'border-left: 4px solid #2563eb')
                && ! str_contains($html, 'Changes:');
        });
        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($other): bool {
            $html = $mail->render();

            return $mail->hasTo($other->email)
                && str_contains($html, 'A booking has been confirmed.')
                && ! str_contains($html, 'You have been given lead-instructor responsibility')
                && ! str_contains($html, 'Bring helmets')
                && ! str_contains($html, 'border-left: 4px solid #2563eb');
        });
    }

    public function test_changing_the_lead_tells_the_new_lead_they_hold_responsibility(): void
    {
        [$booking, $current, $actor] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted);
        $next = User::factory()->create(['name' => 'Riley Lead']);
        $booking->attendees()->attach($next->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        $booking->lead_instructor_id = $current->id;
        $booking->lead_instructor_notes = 'Keys in the hut';
        $booking->status = BookingStatus::Confirmed;
        $booking->save();

        Queue::fake();
        Mail::fake();

        app(UpdateBookingStatusAction::class)->changeLead($booking->fresh(), $actor, $next->id);

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($next, $booking): bool {
            $html = $mail->render();

            return $mail->hasTo($next->email)
                && $mail->envelope()->subject === BookingMailThread::subject($booking->fresh(), 'Updated')
                && str_contains($html, 'Booking updated')
                && str_contains($html, 'A booking you are invited to has changed.')
                && str_contains($html, 'You are the lead instructor')
                && str_contains($html, 'You have been given lead-instructor responsibility for this booking.')
                && str_contains($html, 'Keys in the hut')
                && str_contains($html, 'border-left: 4px solid #2563eb')
                && ! str_contains($html, 'This booking has been updated')
                && ! str_contains($html, 'Changes:');
        });
        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($current): bool {
            $html = $mail->render();

            return $mail->hasTo($current->email)
                && str_contains($html, 'A booking you are invited to has changed.')
                && ! str_contains($html, 'You have been given lead-instructor responsibility')
                && ! str_contains($html, 'Keys in the hut');
        });
        Mail::assertNotQueued(LeadNeededMail::class);
    }

    public function test_a_later_update_includes_lead_notes_without_repeating_the_responsibility_notice(): void
    {
        [$booking, $lead, $actor] = $this->bookingWithAttendee(BookingAttendeeStatus::Accepted);
        $booking->lead_instructor_id = $lead->id;
        $booking->lead_instructor_notes = 'Bring helmets';
        $booking->save();

        $booking->venue_id = Venue::factory()->create()->id;
        $booking->save();

        Queue::fake();
        Mail::fake();

        app(UpdateBookingStatusAction::class)($booking->refresh(), $actor);

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($lead): bool {
            $html = $mail->render();

            return $mail->hasTo($lead->email)
                && str_contains($html, 'Bring helmets')
                && str_contains($html, 'A booking you are invited to has changed.')
                && ! str_contains($html, 'You have been given lead-instructor responsibility');
        });
    }

    public function test_changing_the_activity_bumps_sequence_and_sends_an_update(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee(bookingAttributes: [
            'activity_label' => null,
            'group_name' => null,
        ]);
        $audience = Audience::query()->findOrFail($booking->audience_id);
        $kayaking = Activity::factory()->withAudience($audience)->create(['name' => 'Kayaking']);
        $booking->activity_id = $kayaking->id;
        $booking->save();

        $this->assertSame(1, $booking->sequence);

        Queue::fake();
        Mail::fake();

        app(UpdateBookingStatusAction::class)($booking->refresh(), $actor);

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($attendee): bool {
            $html = $mail->render();

            return $mail->hasTo($attendee->email)
                && str_contains($this->mailLine($html, 'Activity'), 'Kayaking (changed)')
                && str_contains($html, 'background-color: #fafafa')
                && str_contains($html, 'border-left: 4px solid #18181b');
        });
    }

    public function test_same_label_activity_remap_stays_quiet(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee(bookingAttributes: [
            'activity_label' => 'Maintenance',
            'group_name' => '1st Anywhere',
        ]);
        $audience = Audience::query()->findOrFail($booking->audience_id);
        $combined = Activity::factory()->withAudience($audience)->create(['name' => 'Climbing & Abseiling']);
        $sequence = $booking->sequence;

        Queue::fake();
        Mail::fake();

        $booking->activity_id = $combined->id;
        $booking->save();

        $this->assertSame($sequence, $booking->sequence);

        app(UpdateBookingStatusAction::class)($booking->refresh(), $actor);

        $this->assertCount(0, Queue::pushed(SendBookingNotification::class));
        Mail::assertNothingSent();
        $this->assertSame(0, $attendee->fresh()->unreadNotifications()->count());
    }

    public function test_audience_remap_under_group_name_stays_quiet(): void
    {
        [$booking, , $actor] = $this->bookingWithAttendee(bookingAttributes: [
            'activity_label' => null,
            'group_name' => '1st Anywhere',
        ]);
        $otherAudience = Audience::factory()->create(['name' => 'Adults']);
        $booking->loadMissing('activity');
        $booking->activity->activityAudiences()->firstOrCreate([
            'audience_id' => $otherAudience->getKey(),
        ]);
        $sequence = $booking->sequence;

        Queue::fake();
        Mail::fake();

        $booking->audience_id = $otherAudience->id;
        $booking->save();

        $this->assertSame($sequence, $booking->sequence);

        app(UpdateBookingStatusAction::class)($booking->refresh(), $actor);

        $this->assertCount(0, Queue::pushed(SendBookingNotification::class));
        Mail::assertNothingSent();
    }

    public function test_changing_the_activity_label_sends_an_update(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee(bookingAttributes: [
            'activity_label' => 'Maintenance',
        ]);

        Queue::fake();
        Mail::fake();

        $booking->activity_label = 'Tower checks';
        $booking->save();

        $this->assertSame(1, $booking->sequence);

        app(UpdateBookingStatusAction::class)($booking->refresh(), $actor);

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($attendee): bool {
            $html = $mail->render();

            return $mail->hasTo($attendee->email)
                && str_contains($html, 'Changes')
                && str_contains($this->mailLine($html, 'Activity'), 'Tower checks (changed)');
        });
    }

    public function test_changing_the_lead_instructor_sends_an_update_without_bumping_sequence(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee();
        $booking->lead_instructor_id = User::factory()->create(['name' => 'Casey Lead'])->id;
        $booking->save();

        $this->assertSame(0, $booking->sequence);

        Queue::fake();
        Mail::fake();

        app(UpdateBookingStatusAction::class)($booking->refresh(), $actor);

        foreach (Queue::pushed(SendBookingNotification::class) as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($attendee): bool {
            $html = $mail->render();

            return $mail->hasTo($attendee->email)
                && str_contains($html, 'Lead instructor')
                && str_contains($this->mailLine($html, 'Lead instructor'), 'Casey Lead (changed)');
        });
    }

    public function test_two_updates_in_one_window_share_one_summary(): void
    {
        [$booking, $attendee, $actor] = $this->bookingWithAttendee();

        Queue::fake();
        Mail::fake();

        event(new BookingChanged($booking, $actor, ['venue_id' => $booking->venue_id]));
        event(new BookingChanged($booking, $actor, ['activity_id' => $booking->activity_id]));

        $jobs = Queue::pushed(SendBookingNotification::class);
        $this->assertCount(2, $jobs);

        foreach ($jobs as $job) {
            $job->handle();
        }

        Mail::assertSent(BookingChangedMail::class, 1);
        Mail::assertSent(BookingChangedMail::class, function (BookingChangedMail $mail) use ($attendee): bool {
            $html = $mail->render();

            return $mail->hasTo($attendee->email)
                && str_contains($html, 'Activity and Venue');
        });
    }

    public function test_an_invite_on_its_own_is_still_an_invite(): void
    {
        [$booking, $attendee] = $this->bookingWithAttendee();

        Queue::fake();
        Mail::fake();

        event(new BookingInvite($booking, $attendee));

        $jobs = Queue::pushed(SendBookingNotification::class);
        $this->assertCount(1, $jobs);
        $jobs->first()->handle();

        Mail::assertSent(BookingInviteMail::class, 1);
        Mail::assertNotSent(BookingChangedMail::class);
    }

    public function test_booking_mail_thanks_line_uses_team_mail_from_name(): void
    {
        config(['app.name' => 'Activity Teams']);

        [$booking, $attendee] = $this->bookingWithAttendee();
        $booking->team->forceFill([
            'name' => 'Climbing Club',
            'mail_from_name' => 'Fox Coverts Climbing',
        ])->save();

        $html = (new BookingInviteMail($booking->fresh(), $attendee))->render();
        $thanksAt = strpos($html, 'Thanks');

        $this->assertNotFalse($thanksAt);
        $snippet = substr($html, $thanksAt, 240);
        $this->assertStringContainsString('Fox Coverts Climbing', $snippet);
        $this->assertStringNotContainsString('Activity Teams', $snippet);
    }

    /**
     * @param  array<string, mixed>  $bookingAttributes
     * @return array{0: Booking, 1: User, 2: User}
     */
    private function bookingWithAttendee(BookingAttendeeStatus $status = BookingAttendeeStatus::NeedsAction, array $bookingAttributes = []): array
    {
        $actor = User::factory()->teamManager()->create();
        $attendee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create($bookingAttributes);
        $booking->attendees()->attach($attendee->id, [
            'status' => $status->value,
            'token' => BookingAttendance::generateToken(),
        ]);

        return [$booking, $attendee, $actor];
    }

    private function mailLine(string $html, string $label): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html));

        foreach (preg_split("/\n/", $text) ?: [] as $line) {
            $line = trim(preg_replace('/\s+/', ' ', $line) ?? $line);

            if (str_starts_with($line, $label.':')) {
                return $line;
            }
        }

        $this->fail("Missing {$label} line.");
    }
}
