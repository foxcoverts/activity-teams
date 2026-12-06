<?php

namespace App\Support\EmailReply;

use App\Enums\CalendarMethod;
use App\Models\InboundMail;
use App\Support\InboundCalendar;

final class InboundReplySource
{
    /**
     * @return array{
     *     kind: 'imip'|'email'|null,
     *     preferred: ?string,
     *     alternatives: list<array{label: string, text: string}>,
     *     multiple_candidates: bool
     * }
     */
    public function extract(InboundMail $mail): array
    {
        $calendar = $mail->calendar();
        $emailBody = $mail->messageText();
        $alternatives = [];

        $xResponse = $this->firstAttendeeResponseComment($calendar);
        $veventComment = $this->firstComponentComment($calendar);

        if (filled($xResponse)) {
            $alternatives[] = ['label' => 'x_response_comment', 'text' => $xResponse];
        }

        if (filled($veventComment) && $veventComment !== $xResponse) {
            $alternatives[] = ['label' => 'component_comment', 'text' => $veventComment];
        }

        if (filled($emailBody) && ! $this->isReply($calendar)) {
            $alternatives[] = ['label' => 'email_body', 'text' => $emailBody];
        }

        $preferred = $alternatives[0]['text'] ?? null;
        $kind = match ($alternatives[0]['label'] ?? null) {
            'x_response_comment', 'component_comment' => 'imip',
            'email_body' => 'email',
            default => null,
        };

        $parser = new EmailReplyParser;
        $cleanedBodies = [];

        foreach ($alternatives as $alternative) {
            $cleaned = $alternative['label'] === 'email_body'
                ? $parser->parsePlainReply($alternative['text'])->body
                : $parser->parseImipComment($alternative['text'], $this->isReply($calendar) ? null : $emailBody)->body;

            if ($cleaned !== '' && ! in_array($cleaned, $cleanedBodies, true)) {
                $cleanedBodies[] = $cleaned;
            }
        }

        return [
            'kind' => $kind,
            'preferred' => $preferred,
            'alternatives' => $alternatives,
            'multiple_candidates' => count($cleanedBodies) > 1,
        ];
    }

    public function parse(InboundMail $mail): ParseResult
    {
        $extracted = $this->extract($mail);
        $parser = new EmailReplyParser;
        $emailBody = $mail->messageText();

        $calendar = $mail->calendar();

        if ($extracted['kind'] === 'imip' && filled($extracted['preferred'])) {
            $result = $parser->parseImipComment(
                $extracted['preferred'],
                $this->isReply($calendar) ? null : $emailBody,
            );
        } elseif ($this->isReply($calendar)) {
            $result = new ParseResult(body: '', flags: [], sourceUsed: 'email_body');
        } elseif (filled($emailBody)) {
            $result = $parser->parsePlainReply($emailBody);
        } else {
            $result = new ParseResult(body: '', flags: [], sourceUsed: 'email_body');
        }

        if ($extracted['multiple_candidates']) {
            return new ParseResult(
                body: $result->body,
                flags: array_values(array_unique([...$result->flags, 'multiple_candidates'])),
                sourceUsed: $result->sourceUsed,
            );
        }

        return $result;
    }

    public function rawPreview(InboundMail $mail): ?string
    {
        $extracted = $this->extract($mail);

        if (filled($extracted['preferred'])) {
            return $extracted['preferred'];
        }

        if ($this->isReply($mail->calendar())) {
            return null;
        }

        return $mail->messageText();
    }

    private function isReply(?InboundCalendar $calendar): bool
    {
        return $calendar?->method() === CalendarMethod::Reply;
    }

    private function firstAttendeeResponseComment(?InboundCalendar $calendar): ?string
    {
        if (! $calendar instanceof InboundCalendar) {
            return null;
        }

        foreach ($calendar->events() as $event) {
            foreach ($event->attendees() as $attendee) {
                $comment = $attendee->responseComment();

                if (filled($comment)) {
                    return $comment;
                }
            }
        }

        foreach ($calendar->todos() as $todo) {
            foreach ($todo->attendees() as $attendee) {
                $comment = $attendee->responseComment();

                if (filled($comment)) {
                    return $comment;
                }
            }
        }

        return null;
    }

    private function firstComponentComment(?InboundCalendar $calendar): ?string
    {
        if (! $calendar instanceof InboundCalendar) {
            return null;
        }

        foreach ($calendar->events() as $event) {
            $comment = $event->comment();

            if (filled($comment)) {
                return $comment;
            }
        }

        foreach ($calendar->todos() as $todo) {
            $comment = $todo->comment();

            if (filled($comment)) {
                return $comment;
            }
        }

        return null;
    }
}
