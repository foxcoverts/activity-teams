<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CommentVia;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\InboundMail;
use App\Models\User;
use App\Notifications\CommentNotification;
use App\Support\EmailReply\EmailReplyParser;
use App\Support\InboundMailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class ReparseInboundCommentsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_does_not_change_bodies(): void
    {
        [$comment] = $this->commentFromInbound(
            text: "Hello\n\nOn Mon someone wrote:\n\n> quoted",
            body: "Hello\n\nOn Mon someone wrote:\n\n> quoted",
            parserVersion: '0',
        );

        $this->mockArtisan('comments:reparse-inbound', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertSame("Hello\n\nOn Mon someone wrote:\n\n> quoted", $comment->fresh()->body);
    }

    public function test_reparse_narrows_body_without_marking_edited(): void
    {
        Notification::fake();

        [$comment, $mail, $author] = $this->commentFromInbound(
            text: "Hello\n\nOn Mon someone wrote:\n\n> quoted",
            body: "Hello\n\nOn Mon someone wrote:\n\n> quoted",
            parserVersion: '0',
        );

        $recipient = User::factory()->create();
        $recipient->notify(new CommentNotification($comment));

        $created = $comment->created_at?->toDateTimeString();
        $updated = $comment->updated_at?->toDateTimeString();

        $this->mockArtisan('comments:reparse-inbound')->assertSuccessful();

        $comment->refresh();

        $this->assertSame('Hello', $comment->body);
        $this->assertSame(EmailReplyParser::VERSION, $comment->parser_version);
        $this->assertSame($created, $comment->created_at?->toDateTimeString());
        $this->assertSame($updated, $comment->updated_at?->toDateTimeString());
        $this->assertFalse($comment->wasManuallyEdited());
    }

    public function test_skips_manually_edited_comments(): void
    {
        [$comment] = $this->commentFromInbound(
            text: "Hello\n\nOn Mon someone wrote:\n\n> quoted",
            body: 'Original auto body',
            parserVersion: '0',
        );

        $this->travel(2)->seconds();
        $comment->update(['body' => 'Keep my edit']);
        $this->assertTrue($comment->fresh()->wasManuallyEdited());

        $this->mockArtisan('comments:reparse-inbound')->assertSuccessful();

        $this->assertSame('Keep my edit', $comment->fresh()->body);
    }

    /**
     * @return array{0: Comment, 1: InboundMail, 2: User}
     */
    private function commentFromInbound(string $text, string $body, string $parserVersion): array
    {
        $booking = Booking::factory()->create();
        $author = User::factory()->teamMember($booking->team)->create([
            'email' => 'member@example.com',
        ]);
        $booking->attendees()->attach($author->id, [
            'status' => 'accepted',
            'token' => 'token',
        ]);

        $to = InboundMailAddress::forBooking($booking);
        $mail = InboundMail::factory()->create([
            'body' => json_encode([
                'subject' => 'Re: test',
                'date' => now()->toIso8601String(),
                'from' => [
                    'text' => $author->email,
                    'value' => [['address' => $author->email, 'name' => 'Member']],
                ],
                'to' => [
                    'text' => $to,
                    'value' => [['address' => $to, 'name' => null]],
                ],
                'text' => $text,
                'attachments' => [],
            ], JSON_THROW_ON_ERROR),
            'from_address' => $author->email,
            'to_address' => $to,
            'subject' => 'Re: test',
        ]);

        $comment = $booking->comments()->create([
            'author_id' => $author->id,
            'body' => $body,
            'via' => CommentVia::Email,
            'inbound_mail_id' => $mail->id,
            'parser_version' => $parserVersion,
        ]);

        return [$comment, $mail, $author];
    }
}
