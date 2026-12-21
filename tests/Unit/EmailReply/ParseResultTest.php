<?php

declare(strict_types=1);

namespace Tests\Unit\EmailReply;

use App\Support\EmailReply\ParseResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ParseResultTest extends TestCase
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
     * @return \Iterator<string, array{list<string>, bool}>
     */
    public static function needsReviewCases(): \Iterator
    {
        yield 'no flags' => [[], false];
        yield 'calendar notification only' => [['calendar_notification'], false];
        yield 'empty after strip only' => [['empty_after_strip'], false];
        yield 'both benign flags' => [['calendar_notification', 'empty_after_strip'], false];
        yield 'over trimmed' => [['over_trimmed'], true];
        yield 'benign plus review' => [['empty_after_strip', 'multiple_candidates'], true];
    }

    public function test_is_empty_trims_whitespace(): void
    {
        $this->assertTrue((new ParseResult(body: "  \n\t"))->isEmpty());
        $this->assertFalse((new ParseResult(body: 'Hello'))->isEmpty());
    }
}
