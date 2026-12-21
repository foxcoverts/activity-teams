<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\BookingStatus;
use App\Enums\TaskStatus;
use App\Models\Booking;
use App\Models\Task;
use App\Models\Venue;
use App\Support\TimelineUpdateSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimelineUpdateSummaryTest extends TestCase
{
    /**
     * @param  list<string>  $expectedIgnored
     */
    #[DataProvider('transitionProvider')]
    public function test_resolves_status_transition_phrase_and_ignored_attributes(
        ?string $subjectType,
        mixed $oldStatus,
        mixed $newStatus,
        ?string $expectedPhrase,
        array $expectedIgnored,
    ): void {
        $summary = TimelineUpdateSummary::forTransition($subjectType, $oldStatus, $newStatus);

        $this->assertSame($expectedPhrase, $summary->statusPhrase);
        $this->assertSame($expectedIgnored, $summary->ignoredAttributes);
    }

    /**
     * @return \Iterator<string, array{string|null, mixed, mixed, string|null, list<string>}>
     */
    public static function transitionProvider(): \Iterator
    {
        yield 'booking confirmed' => [
            Booking::class,
            BookingStatus::Tentative->value,
            BookingStatus::Confirmed->value,
            'confirmed the booking',
            ['status'],
        ];
        yield 'booking cancelled from tentative' => [
            Booking::class,
            BookingStatus::Tentative->value,
            BookingStatus::Cancelled->value,
            'cancelled the booking',
            ['status'],
        ];
        yield 'booking cancelled from confirmed' => [
            Booking::class,
            BookingStatus::Confirmed->value,
            BookingStatus::Cancelled->value,
            'cancelled the booking',
            ['status'],
        ];
        yield 'booking restored from cancelled' => [
            Booking::class,
            BookingStatus::Cancelled->value,
            BookingStatus::Tentative->value,
            'restored the booking',
            ['status'],
        ];
        yield 'booking returned to tentative from confirmed' => [
            Booking::class,
            BookingStatus::Confirmed->value,
            BookingStatus::Tentative->value,
            'returned the booking to tentative',
            ['status'],
        ];
        yield 'booking tentative with unknown old status' => [
            Booking::class,
            null,
            BookingStatus::Tentative->value,
            null,
            [],
        ];
        yield 'booking unchanged status' => [
            Booking::class,
            BookingStatus::Confirmed->value,
            BookingStatus::Confirmed->value,
            null,
            [],
        ];
        yield 'booking enum instances' => [
            Booking::class,
            BookingStatus::Tentative,
            BookingStatus::Confirmed,
            'confirmed the booking',
            ['status'],
        ];
        yield 'task started' => [
            Task::class,
            TaskStatus::NeedsAction->value,
            TaskStatus::InProcess->value,
            'started the task',
            ['status', 'started_at', 'completed_at'],
        ];
        yield 'task completed' => [
            Task::class,
            TaskStatus::InProcess->value,
            TaskStatus::Completed->value,
            'completed the task',
            ['status', 'completed_at', 'started_at'],
        ];
        yield 'task cancelled' => [
            Task::class,
            TaskStatus::NeedsAction->value,
            TaskStatus::Cancelled->value,
            'cancelled the task',
            ['status'],
        ];
        yield 'task reopened from completed' => [
            Task::class,
            TaskStatus::Completed->value,
            TaskStatus::NeedsAction->value,
            'reopened the task',
            ['status', 'completed_at'],
        ];
        yield 'task reopened from cancelled' => [
            Task::class,
            TaskStatus::Cancelled->value,
            TaskStatus::NeedsAction->value,
            'reopened the task',
            ['status', 'completed_at'],
        ];
        yield 'task unchanged status' => [
            Task::class,
            TaskStatus::InProcess->value,
            TaskStatus::InProcess->value,
            null,
            [],
        ];
        yield 'unrelated subject' => [
            Venue::class,
            'tentative',
            'confirmed',
            null,
            [],
        ];
        yield 'null subject' => [
            null,
            'tentative',
            'confirmed',
            null,
            [],
        ];
    }

    /**
     * @param  list<string>  $clauses
     * @param  array{leadIn: string, listItems: list<string>, escapeLeadIn: bool}|null  $expected
     */
    #[DataProvider('summarizeProvider')]
    public function test_summarizes_clauses_with_and_without_status_phrase(
        ?string $statusPhrase,
        array $clauses,
        ?array $expected,
    ): void {
        $summary = new TimelineUpdateSummary($statusPhrase);

        $this->assertSame($expected, $summary->summarize($clauses));
    }

    /**
     * @return \Iterator<string, array{string|null, list<string>, array{leadIn: string, listItems: list<string>, escapeLeadIn: bool}|null}>
     */
    public static function summarizeProvider(): \Iterator
    {
        yield 'status only' => [
            'confirmed the booking',
            [],
            [
                'leadIn' => 'confirmed the booking.',
                'listItems' => [],
                'escapeLeadIn' => true,
            ],
        ];
        yield 'status with one additional clause' => [
            'confirmed the booking',
            ['set the **lead instructor** to **Phill Sparks**'],
            [
                'leadIn' => 'confirmed the booking, and',
                'listItems' => ['set the **lead instructor** to **Phill Sparks**'],
                'escapeLeadIn' => true,
            ],
        ];
        yield 'status with multiple additional clauses' => [
            'restored the booking',
            ['changed the **start**', 'updated the **team notes**'],
            [
                'leadIn' => 'restored the booking, and',
                'listItems' => ['changed the **start**', 'updated the **team notes**'],
                'escapeLeadIn' => true,
            ],
        ];
        yield 'no status and no clauses' => [
            null,
            [],
            null,
        ];
        yield 'no status with single clause' => [
            null,
            ['set the **audience** to **Scouts**'],
            [
                'leadIn' => 'set the **audience** to **Scouts**.',
                'listItems' => [],
                'escapeLeadIn' => false,
            ],
        ];
        yield 'no status with multiple clauses' => [
            null,
            ['changed the **start**', 'changed the **end**'],
            [
                'leadIn' => 'made some changes:',
                'listItems' => ['changed the **start**', 'changed the **end**'],
                'escapeLeadIn' => true,
            ],
        ];
    }
}
