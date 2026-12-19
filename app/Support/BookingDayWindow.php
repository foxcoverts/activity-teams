<?php

namespace App\Support;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;

/**
 * Calendar-day bounds of a booking in its own timezone.
 *
 * The offline warm horizon covers bookings whose local start date is no later than
 * tomorrow and whose local end date is no earlier than today. Contact display windows
 * (US-18 / US-19) open at local midnight on the start date and close at local midnight
 * after the last day. All bounds are instants, so callers compare against "now" only.
 */
final readonly class BookingDayWindow
{
    private function __construct(
        public CarbonImmutable $firstDayStart,
        public CarbonImmutable $lastDayEnd,
    ) {}

    public static function between(CarbonInterface $startAt, CarbonInterface $endAt, DateTimeZone|string $timezone): self
    {
        $firstDayStart = CarbonImmutable::instance($startAt)->setTimezone($timezone)->startOfDay();
        $lastDayEnd = CarbonImmutable::instance($endAt)->setTimezone($timezone)->startOfDay()->addDay()->startOfDay();

        return new self($firstDayStart, $lastDayEnd);
    }

    public static function forBooking(Booking $booking): ?self
    {
        if ($booking->start_at === null || $booking->end_at === null || $booking->timezone === null) {
            return null;
        }

        return self::between($booking->start_at, $booking->end_at, $booking->timezone);
    }

    /**
     * Local midnight on the day before the booking starts.
     */
    public function warmFrom(): CarbonImmutable
    {
        return $this->firstDayStart->subDay()->startOfDay();
    }

    public function isValid(): bool
    {
        return $this->lastDayEnd->greaterThan($this->firstDayStart);
    }

    public function inWarmHorizon(CarbonInterface $now): bool
    {
        return $this->isValid()
            && $now->greaterThanOrEqualTo($this->warmFrom())
            && $now->lessThan($this->lastDayEnd);
    }
}
