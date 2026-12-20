<?php

namespace App\Support;

use App\Enums\BookingStartProblem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Checks and resolves a relative start expression such as "next Saturday 10:00".
 *
 * Pure logic with no framework dependencies, so it can be unit tested directly.
 */
final class BookingStartExpression
{
    public const int MAX_LENGTH = 100;

    public const int MAX_DAYS_AHEAD = 400;

    private const int SAMPLE_DAYS = 7;

    private const int SAMPLE_MONTHS = 12;

    /**
     * Resolve the expression from a base moment, or null when PHP cannot parse it.
     */
    public static function resolve(string $expression, string $timezone, ?CarbonInterface $now = null): ?CarbonImmutable
    {
        $base = self::base($timezone, $now);

        return self::resolveFrom($expression, $base);
    }

    /**
     * Whether the resolved start is after the base and not too far ahead.
     */
    public static function isUsable(string $expression, string $timezone, ?CarbonInterface $now = null): bool
    {
        $base = self::base($timezone, $now);

        return ! self::problemFrom($expression, $base) instanceof BookingStartProblem;
    }

    /**
     * Find the first reason the expression is not a safe default start.
     *
     * The expression is resolved from several base moments (every weekday, a year of months,
     * the start and end of each day) so a result that is only sometimes in the past is rejected.
     */
    public static function problem(string $expression, string $timezone, ?CarbonInterface $now = null): ?BookingStartProblem
    {
        $expression = trim($expression);

        if ($expression === '') {
            return BookingStartProblem::Blank;
        }

        if (mb_strlen($expression) > self::MAX_LENGTH) {
            return BookingStartProblem::TooLong;
        }

        if (! self::parsesCleanly($expression)) {
            return BookingStartProblem::Malformed;
        }

        foreach (self::sampleBases(self::base($timezone, $now)) as $base) {
            $problem = self::problemFrom($expression, $base);

            if ($problem instanceof BookingStartProblem) {
                return $problem;
            }
        }

        return null;
    }

    private static function base(string $timezone, ?CarbonInterface $now): CarbonImmutable
    {
        $now ??= CarbonImmutable::now();

        return CarbonImmutable::createFromInterface($now)->setTimezone($timezone);
    }

    private static function resolveFrom(string $expression, CarbonImmutable $base): ?CarbonImmutable
    {
        try {
            return $base->modify($expression);
        } catch (Throwable) {
            return null;
        }
    }

    private static function problemFrom(string $expression, CarbonImmutable $base): ?BookingStartProblem
    {
        $expression = trim($expression);

        if ($expression === '' || mb_strlen($expression) > self::MAX_LENGTH || ! self::parsesCleanly($expression)) {
            return BookingStartProblem::Malformed;
        }

        $start = self::resolveFrom($expression, $base);

        if (! $start instanceof CarbonImmutable) {
            return BookingStartProblem::Malformed;
        }

        if ($start->lessThanOrEqualTo($base)) {
            return BookingStartProblem::NotInFuture;
        }

        if ($start->greaterThan($base->addDays(self::MAX_DAYS_AHEAD))) {
            return BookingStartProblem::TooFarAhead;
        }

        return null;
    }

    private static function parsesCleanly(string $expression): bool
    {
        $parsed = date_parse($expression);

        return $parsed['error_count'] === 0 && $parsed['warning_count'] === 0;
    }

    /**
     * @return list<CarbonImmutable>
     */
    private static function sampleBases(CarbonImmutable $now): array
    {
        $days = [];

        for ($offset = 0; $offset < self::SAMPLE_DAYS; $offset++) {
            $days[] = $now->addDays($offset);
        }

        for ($offset = 1; $offset <= self::SAMPLE_MONTHS; $offset++) {
            $month = $now->addMonthsNoOverflow($offset);

            $days[] = $month;
            $days[] = $month->startOfMonth();
            $days[] = $month->endOfMonth();
        }

        $bases = [$now];

        foreach ($days as $day) {
            $bases[] = $day->startOfDay();
            $bases[] = $day->endOfDay();
        }

        return $bases;
    }
}
