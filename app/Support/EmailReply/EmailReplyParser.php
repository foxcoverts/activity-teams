<?php

namespace App\Support\EmailReply;

final class EmailReplyParser
{
    public const string VERSION = '1';

    public function parsePlainReply(string $text): ParseResult
    {
        $source = $this->normaliseNewlines($text);
        $notice = $this->googleCalendarOrganizerNotice($source);

        if ($notice !== null) {
            return new ParseResult(
                body: $notice,
                flags: $notice === '' ? ['calendar_notification'] : [],
                sourceUsed: 'email_body',
            );
        }

        $sourceLength = $this->meaningfulLength($source);

        [$visible, $flags, $preQuoteLength] = $this->extractVisibleText($source);

        $body = trim($visible);

        if ($body === '' && $sourceLength > 0) {
            $flags[] = 'empty_after_strip';
        }

        // Compare against the non-quote portion only so a short reply above a
        // long quoted invite is not treated as over-trimmed.
        if ($body !== '' && $preQuoteLength >= 80) {
            $kept = $this->meaningfulLength($body);

            if ($kept < (int) max(1, $preQuoteLength * 0.1)) {
                $flags[] = 'over_trimmed';
            }
        }

        return new ParseResult(
            body: $body,
            flags: array_values(array_unique($flags)),
            sourceUsed: 'email_body',
        );
    }

    public function parseImipComment(string $icsText, ?string $emailBodyFallback = null): ParseResult
    {
        $unescaped = $this->unescapeIcsText($icsText);
        $result = $this->parsePlainReply($unescaped);
        $result = new ParseResult(
            body: $result->body,
            flags: $result->flags,
            sourceUsed: 'imip_comment',
        );

        if (! $result->isEmpty() && ! in_array('empty_after_strip', $result->flags, true)) {
            return $result;
        }

        if (! filled($emailBodyFallback)) {
            return $result;
        }

        $fallback = $this->parsePlainReply($emailBodyFallback);

        if ($fallback->isEmpty()) {
            return new ParseResult(
                body: '',
                flags: array_values(array_unique([...$result->flags, ...$fallback->flags])),
                sourceUsed: 'email_body',
            );
        }

        return new ParseResult(
            body: $fallback->body,
            flags: $fallback->flags,
            sourceUsed: 'email_body',
        );
    }

    public function unescapeIcsText(string $value): string
    {
        $unfolded = preg_replace("/\r\n[ \t]|\n[ \t]|\r[ \t]/", '', $value) ?? $value;
        $unfolded = str_replace(["\r\n", "\r"], "\n", $unfolded);

        return str_replace(
            ['\\n', '\\N', '\\,', '\\;', '\\\\'],
            ["\n", "\n", ',', ';', '\\'],
            $unfolded,
        );
    }

    /**
     * @return array{0: string, 1: list<string>, 2: int}
     */
    private function extractVisibleText(string $source): array
    {
        $flags = [];
        $lines = explode("\n", $source);
        $visible = [];
        $preQuote = [];
        $quoteStarted = false;
        $signatureStarted = false;
        $sawQuoteHeader = false;
        $sawSignature = false;

        foreach ($lines as $index => $line) {
            $trimmed = rtrim($line);

            if ($signatureStarted) {
                continue;
            }

            if ($this->isSignatureDelimiter($trimmed)) {
                $signatureStarted = true;
                $sawSignature = true;

                continue;
            }

            if ($this->isOutlookMobileFooter($trimmed) || $this->isMicrosoftDisclaimerStart($trimmed)) {
                $signatureStarted = true;
                $sawSignature = true;

                continue;
            }

            if ($quoteStarted) {
                continue;
            }

            if ($this->isQuoteHeader($trimmed, $lines, $index)) {
                $quoteStarted = true;
                $sawQuoteHeader = true;

                continue;
            }

            if ($this->isQuotedLine($trimmed)) {
                $quoteStarted = true;
                $sawQuoteHeader = true;

                continue;
            }

            $visible[] = $trimmed;
            $preQuote[] = $trimmed;
        }

        $body = implode("\n", $visible);
        $body = $this->stripPoliteWrappers($body);
        $preQuoteLength = $this->meaningfulLength(implode("\n", $preQuote));

        if ($sawQuoteHeader && $this->meaningfulLength($body) === 0) {
            $flags[] = 'heavily_quoted';
        }

        if ($sawSignature && $this->meaningfulLength($body) === 0 && $this->meaningfulLength($source) > 0) {
            $flags[] = 'empty_after_strip';
        }

        if ($this->looksAmbiguous($body, $source)) {
            $flags[] = 'ambiguous';
        }

        return [$body, $flags, $preQuoteLength];
    }

    /**
     * Google Calendar emails the organiser a stock "X has declined this invitation"
     * card. That is not a reply. A note typed on the RSVP is kept; the card is not.
     *
     * @return string|null Note text, empty string when there is no note, or null when this is not that mail.
     */
    private function googleCalendarOrganizerNotice(string $source): ?string
    {
        $trimmed = trim($source);

        if (! preg_match(
            '/\A.+ has (?:accepted|declined|tentatively accepted) this invitation(?<note_label> with a note| and left a note)?[.:]?\s*/iu',
            $trimmed,
            $match,
        )) {
            return null;
        }

        $rest = trim(substr($trimmed, strlen($match[0])));
        $hasNote = ($match['note_label'] ?? '') !== '';

        if (! $hasNote) {
            if ($rest !== '' && ! $this->isGoogleCalendarCard($rest)) {
                return null;
            }

            return '';
        }

        return $this->noteBeforeCalendarCard($rest);
    }

    private function isGoogleCalendarCard(string $text): bool
    {
        return str_contains($text, 'Sent by Google Calendar')
            || str_contains($text, 'You are receiving this email because you are the event organizer')
            || str_contains($text, 'You are receiving this email because you are an attendee');
    }

    private function noteBeforeCalendarCard(string $rest): ?string
    {
        if (preg_match('/\A"(.+?)"\s*(?:\R{2,}|\z)/s', $rest, $quoted) === 1) {
            $note = trim($quoted[1]);

            return $note === '' ? null : $note;
        }

        $parts = preg_split("/\R{2,}/", $rest, 2) ?: [];
        $note = trim((string) ($parts[0] ?? ''), " \t\"'");

        if ($note === '' || $this->isGoogleCalendarCard($note)) {
            return null;
        }

        return $note;
    }

    /**
     * Drop letter-style greetings and sign-offs for comment bodies. If that
     * would leave nothing (e.g. the reply was only "Thanks!"), keep the original.
     */
    private function stripPoliteWrappers(string $body): string
    {
        $original = trim($body);
        $stripped = $this->stripLeadingGreetings($original);
        $stripped = $this->stripTrailingSignOffNoise($stripped);
        $stripped = trim($stripped);

        if ($stripped === '' && $original !== '') {
            return $original;
        }

        return $stripped;
    }

    private function stripLeadingGreetings(string $body): string
    {
        $lines = explode("\n", $body);

        while ($lines !== []) {
            $first = trim((string) $lines[0]);

            if ($first === '' || $this->isBareGreeting($first)) {
                array_shift($lines);

                continue;
            }

            break;
        }

        return implode("\n", $lines);
    }

    private function stripTrailingSignOffNoise(string $body): string
    {
        $lines = explode("\n", $body);

        while ($lines !== []) {
            $last = trim((string) end($lines));

            if ($last === '' || $this->isBareSignOff($last) || $this->isTrailingNameOnly($last, $lines)) {
                array_pop($lines);

                continue;
            }

            break;
        }

        return implode("\n", $lines);
    }

    private function isBareGreeting(string $line): bool
    {
        $line = rtrim($line, " \t.!,:;");

        return (bool) preg_match(
            '/^(hi|hello|hey|dear|good\s+(morning|afternoon|evening))(\s+[^\s]+)?$/i',
            $line,
        );
    }

    private function isBareSignOff(string $line): bool
    {
        $line = rtrim($line, " \t.!,:;");

        return (bool) preg_match(
            '/^(sent from my .+|get outlook for .+|(cheers|thanks|thank you|many thanks|regards|kind regards|best|best regards|warm regards|yours|yours sincerely|yours faithfully)(\s*,?\s+[\p{L}\'-]+)?)$/iu',
            $line,
        );
    }

    /**
     * @param  list<string>  $lines
     */
    private function isTrailingNameOnly(string $line, array $lines): bool
    {
        if ($line === '' || str_contains($line, ' ') || strlen($line) > 40) {
            return false;
        }

        if (preg_match('/^[\p{L}\'-]+$/u', $line) !== 1) {
            return false;
        }

        $prior = [];

        for ($i = count($lines) - 2; $i >= 0; $i--) {
            $candidate = trim($lines[$i]);

            if ($candidate === '') {
                continue;
            }

            $prior[] = $candidate;

            break;
        }

        return $prior !== [] && $this->isBareSignOff($prior[0]);
    }

    private function isSignatureDelimiter(string $line): bool
    {
        return $line === '--' || $line === '-- ';
    }

    private function isOutlookMobileFooter(string $line): bool
    {
        return (bool) preg_match('/^get outlook for (ios|android)/i', $line);
    }

    private function isMicrosoftDisclaimerStart(string $line): bool
    {
        if (preg_match('/^this e-?mail and any files transmitted with it contain/i', $line) === 1) {
            return true;
        }

        if (preg_match('/^\[banner\]$/i', $line) === 1) {
            return true;
        }

        if (preg_match('/^www\.[^\s]+(?:<https?:\/\/[^>]+>)?(?:\s+www\.[^\s]+(?:<https?:\/\/[^>]+>)?)*$/i', $line) === 1) {
            return true;
        }

        return (bool) preg_match('/^confidentiality notice/i', $line);
    }

    /**
     * @param  list<string>  $lines
     */
    private function isQuoteHeader(string $line, array $lines, int $index): bool
    {
        if (preg_match('/^-{2,}\s*original message\s*-{2,}$/i', $line) === 1) {
            return true;
        }

        if (preg_match('/^_{2,}$/', $line) === 1) {
            return true;
        }

        if (preg_match('/^from:\s.+/i', $line) === 1 && $this->looksLikeForwardedHeaderBlock($lines, $index)) {
            return true;
        }

        // Gmail / Apple style: "On … wrote:" possibly wrapped across lines.
        if (preg_match('/^on .+wrote:$/i', $line) === 1) {
            return true;
        }

        if (preg_match('/^on .+,?\s*$/i', $line) !== 1) {
            return false;
        }

        $lookahead = '';

        for ($i = $index + 1; $i < min($index + 4, count($lines)); $i++) {
            $lookahead .= ' '.trim($lines[$i]);

            if (preg_match('/wrote:$/i', $lookahead) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $lines
     */
    private function looksLikeForwardedHeaderBlock(array $lines, int $index): bool
    {
        $headers = 0;

        for ($i = $index; $i < min($index + 6, count($lines)); $i++) {
            if (preg_match('/^(from|sent|to|subject|date):\s/i', trim($lines[$i])) === 1) {
                $headers++;
            }
        }

        return $headers >= 2;
    }

    private function isQuotedLine(string $line): bool
    {
        return str_starts_with(ltrim($line), '>');
    }

    private function looksAmbiguous(string $body, string $source): bool
    {
        if ($body === '' || $this->meaningfulLength($source) < 40) {
            return false;
        }

        // Short cleaned body that is only URLs / brackets often means a bad strip.
        $withoutUrls = preg_replace('/https?:\/\/\S+/i', '', $body) ?? $body;
        $withoutUrls = preg_replace('/www\.\S+/i', '', $withoutUrls) ?? $withoutUrls;

        return trim($withoutUrls) === '' && $this->meaningfulLength($source) > 60;
    }

    private function normaliseNewlines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    private function meaningfulLength(string $text): int
    {
        $compact = preg_replace('/\s+/', '', $text) ?? '';

        return strlen($compact);
    }
}
