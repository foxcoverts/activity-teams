<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CommentVia;
use App\Enums\InboundMailOutcome;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\InboundMail;
use App\Models\User;
use App\Support\EmailReply\EmailReplyParser;
use App\Support\InboundMailAddress;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class PostInboundCommentCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_posts_silent_comment_dated_to_inbound_mail(): void
    {
        Mail::fake();
        Notification::fake();

        [$booking, $member, $mail] = $this->mailWithoutComment(
            text: "Thanks — I'll bring the kit.\n\nOn Mon someone wrote:\n\n> quoted",
            createdAt: now()->subDays(3),
        );

        User::factory()->teamManager($booking->team)->create();

        $this->mockArtisan('comments:post-from-inbound', ['mail' => $mail->id])
            ->assertSuccessful();

        $comment = Comment::query()->first();

        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame($mail->id, $comment->inbound_mail_id);
        $this->assertSame($member->id, $comment->author_id);
        $this->assertSame(CommentVia::Email, $comment->via);
        $this->assertSame(EmailReplyParser::VERSION, $comment->parser_version);
        $this->assertSame("Thanks — I'll bring the kit.", $comment->body);
        $this->assertSame(
            $mail->created_at?->toDateTimeString(),
            $comment->created_at?->toDateTimeString(),
        );
        $this->assertSame(
            $mail->created_at?->toDateTimeString(),
            $comment->updated_at?->toDateTimeString(),
        );
        $this->assertFalse($comment->wasManuallyEdited());
        $this->assertSame(InboundMailOutcome::Applied, $mail->fresh()->outcome);

        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public function test_dry_run_does_not_create_a_comment(): void
    {
        Mail::fake();
        Notification::fake();

        [, , $mail] = $this->mailWithoutComment(
            text: "Hello there.\n\nOn Mon someone wrote:\n\n> quoted",
            createdAt: now()->subDay(),
        );

        $this->mockArtisan('comments:post-from-inbound', [
            'mail' => $mail->id,
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertSame(0, Comment::query()->count());
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    public function test_refuses_when_a_comment_already_exists(): void
    {
        [$booking, $member, $mail] = $this->mailWithoutComment(
            text: 'Already handled.',
            createdAt: now()->subDay(),
        );

        $booking->comments()->create([
            'author_id' => $member->id,
            'body' => 'Existing',
            'via' => CommentVia::Email,
            'inbound_mail_id' => $mail->id,
            'parser_version' => EmailReplyParser::VERSION,
        ]);

        $this->mockArtisan('comments:post-from-inbound', ['mail' => $mail->id])
            ->assertFailed();

        $this->assertSame(1, Comment::query()->count());
    }

    /**
     * @return array{0: Booking, 1: User, 2: InboundMail}
     */
    private function mailWithoutComment(string $text, CarbonInterface $createdAt): array
    {
        $booking = Booking::factory()->create();
        $member = User::factory()->teamMember($booking->team)->create([
            'email' => 'member@example.com',
        ]);
        $booking->attendees()->attach($member->id, [
            'status' => 'accepted',
            'token' => 'token',
        ]);

        $to = InboundMailAddress::forBooking($booking);
        $mail = InboundMail::factory()->create([
            'body' => json_encode([
                'subject' => 'Re: test',
                'date' => $createdAt->toIso8601String(),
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
            ], JSON_THROW_ON_ERROR),
            'from_address' => $member->email,
            'to_address' => $to,
            'subject' => 'Re: test',
            'outcome' => InboundMailOutcome::Applied,
            'outcome_detail' => __('Recorded the response from an iMIP reply.'),
            'resource_type' => $booking->getMorphClass(),
            'resource_id' => $booking->id,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return [$booking, $member, $mail];
    }
}
