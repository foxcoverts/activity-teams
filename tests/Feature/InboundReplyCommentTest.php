<?php

declare(strict_types=1);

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

final class InboundReplyCommentTest extends TestCase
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

        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame('See you at the gate.', $comment->body);
        $this->assertSame(CommentVia::Imip, $comment->via);
        $this->assertSame(EmailReplyParser::VERSION, $comment->parser_version);
        $this->assertSame($member->id, $comment->author_id);
        $this->assertSame(InboundMailOutcome::Applied, InboundMail::query()->first()?->outcome);
        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->fresh()->attendees()->findOrFail($member->id)->attendance->status,
        );

        Notification::assertSentTo($manager, CommentNotification::class);
        Mail::assertQueued(CommentMail::class);
    }

    public function test_imip_reply_without_a_calendar_comment_still_records_attendance(): void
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

        // Parser/source selection for empty REPLY bodies lives in EmailReply fixtures
        // and InboundReplySourceTest; this keeps the webhook attendance wiring.
        $this->postMailWebhook($this->payload(
            $booking,
            $member->email,
            $ics,
            text: 'Can I bring a second rope?',
        ))->assertOk();

        $this->assertSame(0, Comment::query()->count());
        $this->assertSame(InboundMailOutcome::Applied, InboundMail::query()->first()?->outcome);
        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->fresh()->attendees()->findOrFail($member->id)->attendance->status,
        );
        Notification::assertNothingSent();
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

        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame(CommentVia::Email, $comment->via);
        $this->assertStringContainsString("Sorry I can't attend", $comment->body);
        $this->assertStringNotContainsString('You have been invited', $comment->body);
        $this->assertSame(InboundMailOutcome::Applied, $mail?->outcome);
        $this->assertSame($mail->id, $comment->inbound_mail_id);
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
        $booking->attendees()->attach($member->id, [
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
