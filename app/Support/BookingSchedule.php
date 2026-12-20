<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A team's default booking start and duration, with safe fallbacks for bad stored data.
 */
final readonly class BookingSchedule
{
    public const string DEFAULT_START = 'next Saturday 10:00';

    /** Whole minutes. */
    public const int DEFAULT_DURATION = 120;

    public function __construct(
        private ?string $startExpression = null,
        private ?int $duration = null,
    ) {}

    public function start(string $timezone, ?CarbonInterface $now = null): CarbonImmutable
    {
        $now = CarbonImmutable::createFromInterface($now ?? CarbonImmutable::now())->setTimezone($timezone);

        if ($this->startExpression !== null && BookingStartExpression::isUsable($this->startExpression, $timezone, $now)) {
            $start = BookingStartExpression::resolve($this->startExpression, $timezone, $now);

            if ($start instanceof CarbonImmutable) {
                return $start;
            }
        }

        return BookingStartExpression::resolve(self::DEFAULT_START, $timezone, $now) ?? $now->addDay();
    }

    public function end(string $timezone, ?CarbonInterface $now = null): CarbonImmutable
    {
        return $this->start($timezone, $now)->addMinutes($this->durationInMinutes());
    }

    public function durationInMinutes(): int
    {
        if ($this->duration !== null && BookingDuration::isWithinBounds($this->duration)) {
            return $this->duration;
        }

        return self::DEFAULT_DURATION;
    }
}
