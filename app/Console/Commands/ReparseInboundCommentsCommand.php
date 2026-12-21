<?php

namespace App\Console\Commands;

use App\Enums\InboundMailOutcome;
use App\Models\Comment;
use App\Models\InboundMail;
use App\Models\InboxNotification;
use App\Notifications\CommentNotification;
use App\Support\EmailReply\EmailReplyParser;
use App\Support\EmailReply\InboundReplySource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Str;

#[Description('Silently re-parse inbound-sourced comments with the current reply parser')]
#[Signature('comments:reparse-inbound
                            {--dry-run : Show diffs without writing}
                            {--mail= : Limit to a single inbound mail id}
                            {--before-version= : Only comments with an older parser_version}')]
class ReparseInboundCommentsCommand extends Command
{
    public function handle(InboundReplySource $source): int
    {
        $query = Comment::query()
            ->with(['inboundMail', 'author'])
            ->whereNotNull('inbound_mail_id');

        if (filled($this->option('mail'))) {
            $query->where('inbound_mail_id', $this->option('mail'));
        }

        if (filled($this->option('before-version'))) {
            $query->where(function (Builder $q): void {
                $q->whereNull('parser_version')
                    ->orWhere('parser_version', '<', (string) $this->option('before-version'));
            });
        }

        $dryRun = (bool) $this->option('dry-run');
        $updated = 0;
        $removed = 0;
        $skipped = 0;

        $query->chunkById(50, function ($comments) use ($source, $dryRun, &$updated, &$removed, &$skipped): void {
            foreach ($comments as $comment) {
                $this->reparseOne($comment, $source, $dryRun, $updated, $removed, $skipped);
            }
        });

        $this->info("updated={$updated} removed={$removed} skipped={$skipped}");

        return self::SUCCESS;
    }

    private function reparseOne(
        Comment $comment,
        InboundReplySource $source,
        bool $dryRun,
        int &$updated,
        int &$removed,
        int &$skipped,
    ): void {
        $comment->loadMissing('inboundMail');

        if ($comment->wasManuallyEdited()) {
            $skipped++;
            $this->line("skip edited {$comment->getKey()}");

            return;
        }

        $mail = $comment->inboundMail;

        if (! $mail instanceof InboundMail) {
            $skipped++;

            return;
        }

        $result = $source->parse($mail);
        $oldBody = $comment->body;
        $newBody = $result->body;

        if ($oldBody === $newBody && $comment->parser_version === EmailReplyParser::VERSION) {
            $skipped++;

            return;
        }

        $this->line(($dryRun ? '[dry-run] ' : '').$comment->getKey());
        $this->line('  old: '.Str::limit(str_replace("\n", ' ', $oldBody), 120));
        $this->line('  new: '.Str::limit(str_replace("\n", ' ', $newBody), 120));

        if ($dryRun) {
            if ($newBody === '') {
                $removed++;
            } else {
                $updated++;
            }

            return;
        }

        if ($newBody === '') {
            $this->deleteInboxRows($comment);
            Comment::withoutTimestamps(fn () => $comment->delete());
            $this->refreshMailOutcome($mail, $result->flags);
            $removed++;

            return;
        }

        Comment::withoutTimestamps(function () use ($comment, $newBody): void {
            $comment->forceFill([
                'body' => $newBody,
                'parser_version' => EmailReplyParser::VERSION,
            ])->save();
        });

        $this->refreshInboxBodies($comment->fresh() ?? $comment);
        $this->refreshMailOutcome($mail, $result->flags, hadComment: true);
        $updated++;
    }

    private function refreshInboxBodies(Comment $comment): void
    {
        $snippet = (string) str($comment->body)->stripTags()->squish()->limit(160);

        InboxNotification::query()
            ->where('type', CommentNotification::class)
            ->orderByDesc('created_at')
            ->limit(200)
            ->get()
            ->each(function (InboxNotification $notification) use ($comment, $snippet): void {
                $data = $notification->data;

                if (($data['rebuild']['comment_id'] ?? null) !== $comment->getKey()) {
                    return;
                }

                $data['body'] = $snippet;
                $notification->forceFill(['data' => $data])->save();
            });
    }

    private function deleteInboxRows(Comment $comment): void
    {
        InboxNotification::query()
            ->where('type', CommentNotification::class)
            ->orderByDesc('created_at')
            ->limit(200)
            ->get()
            ->each(function (InboxNotification $notification) use ($comment): void {
                if (($notification->data['rebuild']['comment_id'] ?? null) !== $comment->getKey()) {
                    return;
                }

                $notification->delete();
            });
    }

    /**
     * @param  list<string>  $flags
     */
    private function refreshMailOutcome(InboundMail $mail, array $flags, bool $hadComment = false): void
    {
        $flags = array_values(array_filter(
            $flags,
            fn (string $flag): bool => $flag !== 'calendar_notification' && $flag !== 'empty_after_strip',
        ));

        if ($flags === []) {
            if ($mail->outcome === InboundMailOutcome::Queued && str_contains((string) $mail->outcome_detail, 'Comment needs review:')) {
                $mail->outcome = InboundMailOutcome::Applied;
                $mail->outcome_detail = $hadComment
                    ? __('Recorded a comment from an email reply.')
                    : __('Recorded the response from an iMIP reply.');
                $mail->handled_at ??= $mail->freshTimestamp();
                $mail->save();
            }

            return;
        }

        $reason = match (true) {
            in_array('heavily_quoted', $flags, true) => __('heavily quoted.'),
            in_array('over_trimmed', $flags, true) => __('possible over-trimming.'),
            default => __('parser flagged this reply.'),
        };

        $mail->outcome = InboundMailOutcome::Queued;
        $mail->outcome_detail = __('Comment needs review: :reason', ['reason' => $reason]);
        $mail->save();
    }
}
