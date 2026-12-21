<?php

declare(strict_types=1);

namespace Tests\Unit\EmailReply;

use App\Models\InboundMail;
use App\Support\EmailReply\InboundReplySource;
use PHPUnit\Framework\TestCase;

final class InboundReplySourceTest extends TestCase
{
    public function test_reply_with_comment_prefers_imip_over_email_body(): void
    {
        $mail = $this->mail(
            text: 'Phill Sparks has accepted this invitation.',
            ics: $this->ics(comment: 'See you at the gate.'),
        );

        $result = (new InboundReplySource)->parse($mail);

        $this->assertSame('See you at the gate.', $result->body);
        $this->assertSame('imip_comment', $result->sourceUsed);
    }

    public function test_reply_without_calendar_comment_ignores_email_body(): void
    {
        $mail = $this->mail(
            text: 'Can I bring a second rope?',
            ics: $this->ics(),
        );

        $result = (new InboundReplySource)->parse($mail);

        $this->assertSame('', $result->body);
        $this->assertSame('email_body', $result->sourceUsed);
    }

    public function test_m365_disclaimer_comment_parses_empty_without_review_flags(): void
    {
        $disclaimer = "www.district.example.org<http://www.district.example.org> www.example.org<http://www.example.org/>\n[Banner]\nThis e-mail and any files transmitted with it contain information that may be confidential or privileged, and are intended solely for the use of the individual or entity to whom they are addressed.";

        $mail = $this->mail(
            text: $disclaimer,
            ics: $this->ics(comment: $disclaimer),
        );

        $result = (new InboundReplySource)->parse($mail);

        $this->assertTrue($result->isEmpty());
        $this->assertFalse($result->needsReview());
        $this->assertContains('empty_after_strip', $result->flags);
    }

    public function test_google_calendar_decline_notice_on_reply_without_comment_is_empty(): void
    {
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

        $mail = $this->mail(
            text: $text,
            ics: $this->ics(partstat: 'DECLINED'),
        );

        $result = (new InboundReplySource)->parse($mail);

        $this->assertTrue($result->isEmpty());
        $this->assertFalse($result->needsReview());
    }

    public function test_plain_email_without_calendar_parses_the_visible_reply(): void
    {
        $text = "Hello.\n\nSorry I can't attend, I will be away.\n\nKind regards\nAlex\n\nOn Wed, 25 Nov 2026, 17:10 Team, <team+example@example.test>\nwrote:\n\n> You have been invited\n>";

        $mail = $this->mail(text: $text, ics: null);

        $result = (new InboundReplySource)->parse($mail);

        $this->assertStringContainsString("Sorry I can't attend", $result->body);
        $this->assertStringNotContainsString('You have been invited', $result->body);
        $this->assertSame('email_body', $result->sourceUsed);
    }

    private function mail(?string $text, ?string $ics): InboundMail
    {
        $payload = [
            'subject' => 'Re: Invitation',
            'text' => $text,
            'attachments' => [],
        ];

        if ($ics !== null) {
            $payload['attachments'][] = [
                'contentType' => 'text/calendar',
                'content' => $ics,
            ];
        }

        $mail = new InboundMail;
        $mail->setRawAttributes([
            'body' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);

        return $mail;
    }

    private function ics(?string $comment = null, string $partstat = 'ACCEPTED'): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'METHOD:REPLY',
            'BEGIN:VEVENT',
            'UID:booking-example@example.test',
            'SEQUENCE:0',
            'DTSTAMP:20261201T120000Z',
            'ATTENDEE;PARTSTAT='.$partstat.':mailto:member@example.com',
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
}
