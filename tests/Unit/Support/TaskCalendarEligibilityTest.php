<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\TaskAttendeeStatus;
use App\Support\TaskCalendarEligibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaskCalendarEligibilityTest extends TestCase
{
    #[DataProvider('statuses')]
    public function test_calendar_actions_follow_the_assignee_partstat(?string $status, bool $allowed): void
    {
        $this->assertSame($allowed, TaskCalendarEligibility::statusAllows($status));
        $this->assertSame(
            $allowed,
            TaskCalendarEligibility::statusAllows($status === null ? null : TaskAttendeeStatus::from($status)),
        );
    }

    /**
     * @return \Iterator<string, array{?string, bool}>
     */
    public static function statuses(): \Iterator
    {
        yield 'awaiting' => [TaskAttendeeStatus::NeedsAction->value, true];
        yield 'accepted' => [TaskAttendeeStatus::Accepted->value, true];
        yield 'maybe' => [TaskAttendeeStatus::Tentative->value, true];
        yield 'in process' => [TaskAttendeeStatus::InProcess->value, true];
        yield 'declined' => [TaskAttendeeStatus::Declined->value, false];
        yield 'completed' => [TaskAttendeeStatus::Completed->value, false];
        yield 'missing' => [null, false];
    }
}
