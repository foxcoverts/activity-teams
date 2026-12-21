<?php

declare(strict_types=1);

namespace App\Support\Weather;

final readonly class BookingForecast
{
    public const int FRESH_SECONDS = 3600;

    public const int RETENTION_SECONDS = 6 * self::FRESH_SECONDS;

    /**
     * @param  list<DailyForecast>  $days
     */
    public function __construct(
        public array $days = [],
        public ?int $fetchedAt = null,
    ) {}
}
