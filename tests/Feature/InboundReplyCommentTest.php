<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\CommentVia;
use App\Enums\InboundMailOutcome;
use App\Mail\CommentMail;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\InboundMail;
use App\Models\User;
use App\Notifications\CommentNotification;
use App\Support\EmailReply\EmailReplyParser;
use App\Support\InboundMailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InboundReplyCommentTest extends TestCase
{
    use RefreshDatabase;

    public function test_imip_reply_with_comment_posts_thread_comment(): void
    {
        Mail::fake();
        Notification::fake();

        [$booking, $member] = $this->bookingWithAttendee();
        $manager = User::factory()->teamManager($booking->team)->create();

        $ics = $this->ics(
            $booking,
            $member->email,
            'REPLY',
            'ACCEPTED',
            (int) $booking->sequence,
            comment: 'See you at the gate.',
        );

        $this->postMailWebhook($this->payload($booking, $member->email, $ics, text: 'See you at the gate.'))
            ->assertOk();

        $comment = Comment::query()->first();

        $this->assertNotNull($comment);
        $this->assertSame('See you at the gate.', $comment->body);
        $this->assertSame(CommentVia::Imip, $comment->via);
        $this->assertSame(EmailReplyParser::VERSION, $comment->parser_version);
        $this->assertSame($member->getKey(), $comment->author_id);
        $this->assertSame(InboundMailOutcome::Applied, InboundMail::query()->first()?->outcome);
        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->fresh()->attendees()->find($member->getKey())?->attendance?->status,
        );

        Notification::assertSentTo($manager, CommentNotification::class);
        Mail::assertQueued(CommentMail::class);
    }

    public function test_m365_signature_comment_does_not_post_and_queues_for_review(): void
    {
        Mail::fake();
        Notification::fake();

        [$booking, $member] = $this->bookingWithAttendee();

        $disclaimer = "www.district.example.org<http://www.district.example.org> www.example.org<http://www.example.org/>\n[Banner]\nThis e-mail and any files transmitted with it contain information that may be confidential or privileged, and are intended solely for the use of the individual or entity to whom they are addressed.";

        $ics = $this->ics(
            $booking,
            $member->email,
            'REPLY',
            'ACCEPTED',
            (int) $booking->sequence,
            comment: $disclaimer,
        );

        $this->postMailWebhook($this->payload($booking, $member->email, $ics, text: $disclaimer))
            ->assertOk();

        $mail = InboundMail::query()->first();

        $this->assertSame(0, Comment::query()->count());
        $this->assertSame(InboundMailOutcome::Queued, $mail?->outcome);
        $this->assertStringContainsString('Comment needs review:', (string) $mail?->outcome_detail);
        $this->assertStringContainsString('Response recorded.', (string) $mail?->outcome_detail);
        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->fresh()->attendees()->find($member->getKey())?->attendance?->status,
        );
        Notification::assertNothingSent();
    }

    public function test_google_calendar_decline_notice_records_response_without_a_comment(): void
    {
        Mail::fake();
        Notification::fake();

        [$booking, $member] = $this->bookingWithAttendee();

        $text = <<<'TXT'
        Alex Example has declined this invitation.

        Example Activity — Team
        Saturday 12 Dec 2026 ⋅ 9am – 3pm

        Organizer
        Fox Coverts Climbing Team
        person@example.test

        ~~//~~
        Sent by Google Calendar: https://calendar.google.com/calendar/

        You are receiving this email because you are the event organizer.
        TXT;

        $ics = $this->ics(
            $booking,
            $member->email,
            'REPLY',
            'DECLINED',
            (int) $booking->sequence,
        );

        $this->postMailWebhook($this->payload($booking, $member->email, $ics, text: $text))
            ->assertOk();

        $mail = InboundMail::query()->first();

        $this->assertSame(0, Comment::query()->count());
        $this->assertSame(InboundMailOutcome::Applied, $mail?->outcome);
        $this->assertStringNotContainsString('Comment needs review:', (string) $mail?->outcome_detail);
        $this->assertSame(
            BookingAttendeeStatus::Declined,
            $booking->fresh()->attendees()->find($member->getKey())?->attendance?->status,
        );
        Notification::assertNothingSent();
    }

    public function test_imip_reply_without_a_calendar_comment_does_not_post_the_email_body(): void
    {
        Mail::fake();
        Notification::fake();

        [$booking, $member] = $this->bookingWithAttendee();

        $ics = $this->ics(
            $booking,
            $member->email,
            'REPLY',
            'ACCEPTED',
            (int) $booking->sequence,
        );

        $this->postMailWebhook($this->payload(
            $booking,
            $member->email,
            $ics,
            text: 'Can I bring a second rope?',
        ))->assertOk();

        $mail = InboundMail::query()->first();

        $this->assertSame(0, Comment::query()->count());
        $this->assertSame(InboundMailOutcome::Applied, $mail?->outcome);
        $this->assertStringNotContainsString('Comment needs review:', (string) $mail?->outcome_detail);
        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->fresh()->attendees()->find($member->getKey())?->attendance?->status,
        );
        Notification::assertNothingSent();
    }

    public function test_imip_reply_posts_the_calendar_comment_when_the_email_body_differs(): void
    {
        Mail::fake();
        Notification::fake();

        [$booking, $member] = $this->bookingWithAttendee();

        $ics = $this->ics(
            $booking,
            $member->email,
            'REPLY',
            'ACCEPTED',
            (int) $booking->sequence,
            comment: 'See you at the gate.',
        );

        $this->postMailWebhook($this->payload(
            $booking,
            $member->email,
            $ics,
            text: 'Phill Sparks has accepted this invitation.',
        ))->assertOk();

        $comment = Comment::query()->first();

        $this->assertNotNull($comment);
        $this->assertSame('See you at the gate.', $comment->body);
        $this->assertSame(CommentVia::Imip, $comment->via);
        $this->assertSame(1, Comment::query()->count());
        $this->assertSame(InboundMailOutcome::Applied, InboundMail::query()->first()?->outcome);
    }

    public function test_plain_email_reply_posts_comment(): void
    {
        Mail::fake();
        Notification::fake();

        [$booking, $member] = $this->bookingWithAttendee();

        $text = "Hello.\n\nSorry I can't attend, I will be away.\n\nKind regards\nAlex\n\nOn Wed, 25 Nov 2026, 17:10 Team, <team+example@example.test>\nwrote:\n\n> You have been invited\n>";

        $to = InboundMailAddress::forBooking($booking);

        $this->postMailWebhook([
            'subject' => 'Re: Invitation',
            'date' => now()->toIso8601String(),
            'from' => [
                'text' => $member->email,
                'value' => [['address' => $member->email, 'name' => 'Member']],
            ],
            'to' => [
                'text' => $to,
                'value' => [['address' => $to, 'name' => null]],
            ],
            'text' => $text,
            'attachments' => [],
        ])->assertOk();

        $comment = Comment::query()->first();
        $mail = InboundMail::query()->first();

        $this->assertNotNull($comment);
        $this->assertSame(CommentVia::Email, $comment->via);
        $this->assertStringContainsString("Sorry I can't attend", $comment->body);
        $this->assertStringNotContainsString('You have been invited', $comment->body);
        $this->assertSame(InboundMailOutcome::Applied, $mail?->outcome);
        $this->assertSame($mail?->getKey(), $comment->inbound_mail_id);
    }

    /**
     * @return array{0: Booking, 1: User}
     */
    private function bookingWithAttendee(BookingAttendeeStatus $status = BookingAttendeeStatus::NeedsAction): array
    {
        $booking = Booking::factory()->create();
        $member = User::factory()->teamMember($booking->team)->create([
            'email' => 'member@example.com',
        ]);
        $booking->attendees()->attach($member->getKey(), [
            'status' => $status->value,
            'token' => 'invite-token',
        ]);

        return [$booking, $member];
    }

    private function ics(
        Booking $booking,
        string $email,
        string $method,
        string $partstat,
        int $sequence,
        ?string $comment = null,
    ): string {
        $uid = InboundMailAddress::forBooking($booking);
        $lines = [
            'BEGIN:VCALENDAR',
            'METHOD:'.$method,
            'BEGIN:VEVENT',
            'UID:'.$uid,
            'SEQUENCE:'.$sequence,
            'DTSTAMP:'.now()->format('Ymd\THis\Z'),
            'ATTENDEE;PARTSTAT='.$partstat.':mailto:'.$email,
        ];

        if (filled($comment)) {
            $escaped = str_replace(
                ["\n", ',', ';'],
                ['\\n', '\\,', '\\;'],
                $comment,
            );
            $lines[] = 'COMMENT;LANGUAGE=en-GB:'.$escaped;
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';
        $lines[] = '';

        return implode("\r\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Booking $booking, string $from, string $ics, ?string $text = null): array
    {
        $to = InboundMailAddress::forBooking($booking);

        return [
            'subject' => 'Accepted: '.$booking->activity->name,
            'date' => now()->toIso8601String(),
            'from' => [
                'text' => $from,
                'value' => [['address' => $from, 'name' => 'Member']],
            ],
            'to' => [
                'text' => $to,
                'value' => [['address' => $to, 'name' => null]],
            ],
            'text' => $text,
            'attachments' => [[
                'contentType' => 'text/calendar',
                'content' => $ics,
            ]],
            'html' => '<p>reply</p>',
        ];
    }
}
