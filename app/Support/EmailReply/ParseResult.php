<?php

namespace App\Support\EmailReply;

final class ParseResult
{
    /**
     * @param  list<string>  $flags
     */
    public function __construct(
        public readonly string $body,
        public readonly array $flags = [],
        public readonly string $sourceUsed = 'email_body',
    ) {}

    public function needsReview(): bool
    {
        foreach ($this->flags as $flag) {
            if ($flag !== 'calendar_notification' && $flag !== 'empty_after_strip') {
                return true;
            }
        }

        return false;
    }

    public function isEmpty(): bool
    {
        return trim($this->body) === '';
    }
}
