<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\OfflineEventTime;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class OfflineEventTimeTest extends TestCase
{
    private CarbonImmutable $serverNow;

    private CarbonImmutable $oldestAllowed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serverNow = CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC');
        $this->oldestAllowed = $this->serverNow->subMonths(6);
    }

    public function test_device_clock_offset_is_corrected_using_the_device_now(): void
    {
        // The phone runs ten minutes fast; it acknowledged forty of its minutes ago.
        $deviceNow = CarbonImmutable::parse('2026-11-10 12:10:00', 'UTC');
        $deviceEvent = CarbonImmutable::parse('2026-11-10 11:30:00', 'UTC');

        $resolved = OfflineEventTime::resolve($deviceEvent, $deviceNow, $this->serverNow, $this->oldestAllowed);

        $this->assertSame('2026-11-10T11:20:00+00:00', $resolved?->toIso8601String());
    }

    public function test_an_event_after_the_device_now_is_rejected(): void
    {
        $deviceNow = CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC');

        $this->assertNull(OfflineEventTime::resolve(
            $deviceNow->addMinutes(5),
            $deviceNow,
            $this->serverNow,
            $this->oldestAllowed,
        ));
    }

    public function test_small_skew_is_clamped_to_the_server_now(): void
    {
        $deviceNow = CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC');

        $resolved = OfflineEventTime::resolve($deviceNow->addSeconds(30), $deviceNow, $this->serverNow, $this->oldestAllowed);

        $this->assertSame($this->serverNow->toIso8601String(), $resolved?->toIso8601String());
    }

    public function test_an_event_older_than_retention_is_rejected(): void
    {
        $deviceNow = $this->serverNow;

        $this->assertNull(OfflineEventTime::resolve(
            $this->oldestAllowed->subDay(),
            $deviceNow,
            $this->serverNow,
            $this->oldestAllowed,
        ));
    }
}
