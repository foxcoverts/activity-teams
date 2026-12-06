<?php

namespace App\Actions;

use App\Enums\CommentVia;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\InboundMail;
use App\Models\Task;
use App\Models\User;
use App\Support\EmailReply\EmailReplyParser;
use App\Support\EmailReply\InboundReplySource;
use App\Support\EmailReply\ParseResult;
use DateTimeInterface;
use Illuminate\Support\Facades\Gate;

final class PostInboundReplyCommentAction
{
    public function __construct(
        private readonly InboundReplySource $source = new InboundReplySource,
    ) {}

    /**
     * @return array{comment: ?Comment, result: ?ParseResult, queued: bool, detail: ?string}
     */
    public function handle(
        InboundMail $mail,
        Booking|Task $commentable,
        User $author,
        bool $responseRecorded = false,
        bool $notify = true,
        ?DateTimeInterface $createdAt = null,
    ): array {
        $extracted = $this->source->extract($mail);
        $hadSource = filled($extracted['preferred']) || filled($mail->messageText());

        if (! $hadSource) {
            return [
                'comment' => null,
                'result' => null,
                'queued' => false,
                'detail' => null,
            ];
        }

        $result = $this->source->parse($mail);

        if ($result->isEmpty()) {
            if (! $result->needsReview()) {
                return [
                    'comment' => null,
                    'result' => $result,
                    'queued' => false,
                    'detail' => null,
                ];
            }

            return [
                'comment' => null,
                'result' => $result,
                'queued' => true,
                'detail' => $this->prefixResponse(
                    $responseRecorded,
                    __('Comment needs review: :reason', [
                        'reason' => $this->reviewReason($result),
                    ]),
                ),
            ];
        }

        if (! Gate::forUser($author)->allows('create', [Comment::class, $commentable])) {
            return [
                'comment' => null,
                'result' => $result,
                'queued' => true,
                'detail' => $this->prefixResponse(
                    $responseRecorded,
                    __('Comment not posted: this person cannot comment on this :type.', [
                        'type' => $commentable instanceof Booking ? __('booking') : __('task'),
                    ]),
                ),
            ];
        }

        $via = match (true) {
            $mail->calendar() === null => CommentVia::Email,
            $result->sourceUsed === 'imip_comment' => CommentVia::Imip,
            default => CommentVia::Email,
        };

        $comment = (new PostCommentAction)($commentable, $author, $result->body, [
            'via' => $via,
            'inbound_mail_id' => $mail->getKey(),
            'parser_version' => EmailReplyParser::VERSION,
            'notify' => $notify,
            'created_at' => $createdAt,
        ]);

        $queued = $result->needsReview();

        return [
            'comment' => $comment,
            'result' => $result,
            'queued' => $queued,
            'detail' => $queued
                ? $this->prefixResponse(
                    $responseRecorded,
                    __('Comment needs review: :reason', [
                        'reason' => $this->reviewReason($result),
                    ]),
                )
                : null,
        ];
    }

    private function prefixResponse(bool $responseRecorded, string $detail): string
    {
        if (! $responseRecorded) {
            return $detail;
        }

        return __('Response recorded. :detail', ['detail' => $detail]);
    }

    private function reviewReason(ParseResult $result): string
    {
        if (in_array('empty_after_strip', $result->flags, true)) {
            return __('signature/disclaimer left nothing to post.');
        }

        if (in_array('heavily_quoted', $result->flags, true)) {
            return __('heavily quoted.');
        }

        if (in_array('over_trimmed', $result->flags, true)) {
            return __('possible over-trimming.');
        }

        if (in_array('multiple_candidates', $result->flags, true)) {
            return __('multiple reply candidates differed.');
        }

        if (in_array('ambiguous', $result->flags, true)) {
            return __('ambiguous reply content.');
        }

        return __('parser flagged this reply.');
    }
}
