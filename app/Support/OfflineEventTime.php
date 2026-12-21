<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Places a device-recorded event on the server clock. Each sync sends the device's own
 * "now", so the device–server delta corrects a phone whose clock is wrong.
 */
final class OfflineEventTime
{
    public const int MAX_FUTURE_SKEW_SECONDS = 120;

    /**
     * Returns null when the event cannot be right: after the device's own "now", or older
     * than the oldest time still worth keeping.
     */
    public static function resolve(
        CarbonInterface $deviceEventTime,
        CarbonInterface $deviceNow,
        CarbonInterface $serverNow,
        CarbonInterface $oldestAllowed,
    ): ?CarbonImmutable {
        $deviceEventMs = (int) $deviceEventTime->getPreciseTimestamp(3);
        $deviceNowMs = (int) $deviceNow->getPreciseTimestamp(3);

        if ($deviceEventMs > $deviceNowMs + self::MAX_FUTURE_SKEW_SECONDS * 1000) {
            return null;
        }

        $offsetMs = (int) $serverNow->getPreciseTimestamp(3) - $deviceNowMs;
        $event = CarbonImmutable::createFromTimestampMsUTC($deviceEventMs + $offsetMs);

        if ($event->greaterThan($serverNow)) {
            $event = CarbonImmutable::instance($serverNow)->utc();
        }

        return $event->lessThan($oldestAllowed) ? null : $event;
    }
}
