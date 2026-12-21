<?php

namespace App\Console\Commands;

use App\Actions\PostInboundReplyCommentAction;
use App\Enums\InboundMailOutcome;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\InboundMail;
use App\Models\Task;
use App\Models\User;
use App\Support\EmailReply\InboundReplySource;
use App\Support\InboundMailAddress;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Description('Post a thread comment from an existing inbound mail, dated to when the mail arrived, without notifying anyone')]
#[Signature('comments:post-from-inbound
                            {mail : The inbound mail id}
                            {--dry-run : Show the parsed comment without writing}')]
class PostInboundCommentCommand extends Command
{
    public function handle(PostInboundReplyCommentAction $poster, InboundReplySource $source): int
    {
        $mail = InboundMail::query()->with('resource')->find($this->argument('mail'));

        if (! $mail instanceof InboundMail) {
            $this->error('Inbound mail not found.');

            return self::FAILURE;
        }

        if ($mail->linkedComment() instanceof Comment) {
            $this->error('This inbound mail already has a comment.');

            return self::FAILURE;
        }

        $commentable = $this->resolveCommentable($mail);

        if (! $commentable instanceof Booking && ! $commentable instanceof Task) {
            $this->error('Could not resolve a booking or task for this inbound mail.');

            return self::FAILURE;
        }

        $author = filled($mail->from_address)
            ? User::query()->where('email', $mail->from_address)->first()
            : null;

        if (! $author instanceof User) {
            $this->error('The reply came from an address that is not linked to a team member.');

            return self::FAILURE;
        }

        $occurredAt = $mail->created_at;

        if ((bool) $this->option('dry-run')) {
            return $this->preview($mail, $commentable, $author, $source, $occurredAt?->toDateTimeString());
        }

        $posted = $poster->handle(
            $mail,
            $commentable,
            $author,
            responseRecorded: false,
            notify: false,
            createdAt: $occurredAt,
        );

        if ($posted['comment'] === null) {
            $this->error($posted['detail'] ?? 'No comment could be posted from this inbound mail.');

            return self::FAILURE;
        }

        $comment = $posted['comment'];

        $mail->resource()->associate($commentable);

        if ($posted['queued'] && filled($posted['detail'])) {
            $mail->outcome = InboundMailOutcome::Queued;
            $mail->outcome_detail = $posted['detail'];
            $mail->handled_at ??= $mail->freshTimestamp();
            $mail->save();

            $this->warn($posted['detail']);
        } else {
            $mail->outcome = InboundMailOutcome::Applied;
            $mail->outcome_detail = __('Recorded a comment from an email reply.');
            $mail->handled_at ??= $mail->freshTimestamp();
            $mail->save();
        }

        $this->info(sprintf(
            'Posted comment %s on %s %s (created_at=%s, via=%s)',
            $comment->getKey(),
            $commentable instanceof Booking ? 'booking' : 'task',
            $commentable->getKey(),
            $comment->created_at?->toDateTimeString(),
            $comment->via->value,
        ));
        $this->line(Str::limit(str_replace("\n", ' ', $comment->body), 200));

        return self::SUCCESS;
    }

    private function preview(
        InboundMail $mail,
        Booking|Task $commentable,
        User $author,
        InboundReplySource $source,
        ?string $createdAt,
    ): int {
        $result = $source->parse($mail);

        if ($result->isEmpty()) {
            $this->error('Parser produced an empty comment body.');

            return self::FAILURE;
        }

        if (! $author->can('create', [Comment::class, $commentable])) {
            $this->error(__('Comment not posted: this person cannot comment on this :type.', [
                'type' => $commentable instanceof Booking ? __('booking') : __('task'),
            ]));

            return self::FAILURE;
        }

        $this->info(sprintf(
            '[dry-run] Would post on %s %s as %s (created_at=%s)',
            $commentable instanceof Booking ? 'booking' : 'task',
            $commentable->getKey(),
            $author->email,
            $createdAt,
        ));
        $this->line(Str::limit(str_replace("\n", ' ', $result->body), 200));

        if ($result->needsReview()) {
            $this->warn('Parser would flag this reply for review.');
        }

        return self::SUCCESS;
    }

    private function resolveCommentable(InboundMail $mail): Booking|Task|null
    {
        $resource = $mail->resource;

        if ($resource instanceof Booking || $resource instanceof Task) {
            return $resource;
        }

        if (! filled($mail->to_address)) {
            return null;
        }

        $fromAddress = InboundMailAddress::findResource($mail->to_address);

        return $fromAddress instanceof Booking || $fromAddress instanceof Task
            ? $fromAddress
            : null;
    }
}
