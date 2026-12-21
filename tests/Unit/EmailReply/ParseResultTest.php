<?php

namespace Tests\Unit\EmailReply;

use App\Support\EmailReply\ParseResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ParseResultTest extends TestCase
{
    /**
     * @param  list<string>  $flags
     */
    #[DataProvider('needsReviewCases')]
    public function test_needs_review(array $flags, bool $expected): void
    {
        $result = new ParseResult(body: '', flags: $flags);

        $this->assertSame($expected, $result->needsReview());
    }

    /**
     * @return array<string, array{list<string>, bool}>
     */
    public static function needsReviewCases(): array
    {
        return [
            'no flags' => [[], false],
            'calendar notification only' => [['calendar_notification'], false],
            'empty after strip only' => [['empty_after_strip'], false],
            'both benign flags' => [['calendar_notification', 'empty_after_strip'], false],
            'over trimmed' => [['over_trimmed'], true],
            'benign plus review' => [['empty_after_strip', 'multiple_candidates'], true],
        ];
    }

    public function test_is_empty_trims_whitespace(): void
    {
        $this->assertTrue((new ParseResult(body: "  \n\t"))->isEmpty());
        $this->assertFalse((new ParseResult(body: 'Hello'))->isEmpty());
    }
}
