<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\TaskOverdue;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaskOverdueTest extends TestCase
{
    private const string NOW = '2026-12-23 10:00:00';

    /**
     * @return \Iterator<string, array{?string, bool, ?string, bool}>
     */
    public static function notices(): \Iterator
    {
        yield 'due in the past' => ['2026-12-22 09:00:00', false, null, true];
        yield 'due right now' => [self::NOW, false, null, true];
        yield 'due in the future' => ['2026-12-24 09:00:00', false, null, false];
        yield 'no due date' => [null, false, null, false];
        yield 'completed or cancelled' => ['2026-12-22 09:00:00', true, null, false];
        yield 'already notified' => ['2026-12-22 09:00:00', false, '2026-12-23 00:00:00', false];
    }

    #[DataProvider('notices')]
    public function test_needs_notice_only_for_open_unnotified_tasks_past_their_due_time(
        ?string $dueAt,
        bool $isClosed,
        ?string $notifiedAt,
        bool $expected,
    ): void {
        $this->assertSame($expected, TaskOverdue::needsNotice(
            $this->time($dueAt),
            $isClosed,
            $this->time($notifiedAt),
            new CarbonImmutable(self::NOW),
        ));
    }

    /**
     * @return \Iterator<string, array{?string, bool}>
     */
    public static function rearms(): \Iterator
    {
        yield 'moved to another past date' => ['2026-12-20 09:00:00', false];
        yield 'moved into the future' => ['2026-12-30 09:00:00', true];
        yield 'due date cleared' => [null, false];
    }

    #[DataProvider('rearms')]
    public function test_only_a_future_due_date_rearms_the_notice(?string $newDueAt, bool $expected): void
    {
        $this->assertSame($expected, TaskOverdue::rearmsNotice($this->time($newDueAt), new CarbonImmutable(self::NOW)));
    }

    private function time(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : new CarbonImmutable($value);
    }
}
