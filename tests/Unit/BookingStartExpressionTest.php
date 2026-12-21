<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\BookingStartProblem;
use App\Support\BookingStartExpression;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingStartExpressionTest extends TestCase
{
    private function wednesdayNoon(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-09 12:00:00', 'Europe/London');
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function safeExpressions(): \Iterator
    {
        yield 'next Saturday' => ['next Saturday 10:00'];
        yield 'next Monday evening' => ['next Monday 18:00'];
        yield 'first Saturday of next month' => ['first Saturday of next month 10:00'];
        yield 'tomorrow' => ['tomorrow 10:00'];
        yield 'padded with spaces' => ['  next Saturday 10:00  '];
    }

    #[DataProvider('safeExpressions')]
    public function test_accepts_expressions_that_always_resolve_to_a_near_future_start(string $expression): void
    {
        $this->assertNull(BookingStartExpression::problem($expression, 'Europe/London', $this->wednesdayNoon()));
    }

    /**
     * @return \Iterator<string, array{string, BookingStartProblem}>
     */
    public static function unsafeExpressions(): \Iterator
    {
        yield 'blank' => ['', BookingStartProblem::Blank];
        yield 'only spaces' => ['   ', BookingStartProblem::Blank];
        yield 'too long' => [str_repeat('next Saturday 10:00 ', 6), BookingStartProblem::TooLong];
        yield 'not a date' => ['banana', BookingStartProblem::Malformed];
        yield 'impossible time' => ['next Saturday 25:00', BookingStartProblem::Malformed];
        yield 'now' => ['now', BookingStartProblem::NotInFuture];
        yield 'yesterday' => ['yesterday 10:00', BookingStartProblem::NotInFuture];
        yield 'today passes during the day' => ['today 10:00', BookingStartProblem::NotInFuture];
        yield 'this Saturday passes on Saturday' => ['saturday 10:00', BookingStartProblem::NotInFuture];
        yield 'month end passes late in the month' => ['last day of this month 10:00', BookingStartProblem::NotInFuture];
        yield 'fixed date goes stale' => ['2027-01-01 10:00', BookingStartProblem::NotInFuture];
        yield 'years ahead' => ['+5 years', BookingStartProblem::TooFarAhead];
    }

    #[DataProvider('unsafeExpressions')]
    public function test_rejects_expressions_that_are_unparseable_stale_or_too_far_ahead(string $expression, BookingStartProblem $expected): void
    {
        $this->assertSame($expected, BookingStartExpression::problem($expression, 'Europe/London', $this->wednesdayNoon()));
    }

    public function test_resolves_next_saturday_from_midweek(): void
    {
        $start = BookingStartExpression::resolve('next Saturday 10:00', 'Europe/London', $this->wednesdayNoon());

        $this->assertSame('2026-12-12 10:00', $start?->format('Y-m-d H:i'));
    }

    public function test_next_saturday_on_a_saturday_means_the_following_week(): void
    {
        $saturday = CarbonImmutable::parse('2026-12-12 09:00:00', 'Europe/London');

        $start = BookingStartExpression::resolve('next Saturday 10:00', 'Europe/London', $saturday);

        $this->assertSame('2026-12-19 10:00', $start?->format('Y-m-d H:i'));
    }

    public function test_resolves_in_the_given_timezone_across_a_date_line(): void
    {
        $now = CarbonImmutable::parse('2026-12-12 02:00:00', 'UTC');

        $london = BookingStartExpression::resolve('next Saturday 10:00', 'Europe/London', $now);
        $newYork = BookingStartExpression::resolve('next Saturday 10:00', 'America/New_York', $now);

        $this->assertSame('2026-12-19 10:00', $london?->format('Y-m-d H:i'));
        $this->assertSame('2026-12-12 10:00', $newYork?->format('Y-m-d H:i'));
    }

    public function test_keeps_local_time_when_the_clocks_change(): void
    {
        $saturdayBeforeClocksChange = CarbonImmutable::parse('2027-03-27 12:00:00', 'Europe/London');

        $start = BookingStartExpression::resolve('next Sunday 10:00', 'Europe/London', $saturdayBeforeClocksChange);

        $this->assertSame('2027-03-28 10:00', $start?->format('Y-m-d H:i'));
        $this->assertSame('2027-03-28 09:00', $start->utc()->format('Y-m-d H:i'));
    }

    public function test_resolve_returns_null_for_an_unparseable_expression(): void
    {
        $this->assertNull(BookingStartExpression::resolve('banana', 'Europe/London', $this->wednesdayNoon()));
    }

    public function test_is_usable_only_for_a_future_start_within_the_limit(): void
    {
        $now = $this->wednesdayNoon();

        $this->assertTrue(BookingStartExpression::isUsable('next Saturday 10:00', 'Europe/London', $now));
        $this->assertFalse(BookingStartExpression::isUsable('yesterday 10:00', 'Europe/London', $now));
        $this->assertFalse(BookingStartExpression::isUsable('+5 years', 'Europe/London', $now));
        $this->assertFalse(BookingStartExpression::isUsable('banana', 'Europe/London', $now));
    }
}
