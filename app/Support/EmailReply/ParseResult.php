<?php

declare(strict_types=1);

namespace App\Support\EmailReply;

final readonly class ParseResult
{
    /**
     * @param  list<string>  $flags
     */
    public function __construct(
        public string $body,
        public array $flags = [],
        public string $sourceUsed = 'email_body',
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
