<?php

namespace Tests\Unit;

use App\Enums\BookingStatus;
use App\Enums\TaskStatus;
use App\Models\Booking;
use App\Models\Task;
use App\Models\Venue;
use App\Support\TimelineUpdateSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TimelineUpdateSummaryTest extends TestCase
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
     * @return array<string, array{0: ?string, 1: mixed, 2: mixed, 3: ?string, 4: list<string>}>
     */
    public static function transitionProvider(): array
    {
        return [
            'booking confirmed' => [
                Booking::class,
                BookingStatus::Tentative->value,
                BookingStatus::Confirmed->value,
                'confirmed the booking',
                ['status'],
            ],
            'booking cancelled from tentative' => [
                Booking::class,
                BookingStatus::Tentative->value,
                BookingStatus::Cancelled->value,
                'cancelled the booking',
                ['status'],
            ],
            'booking cancelled from confirmed' => [
                Booking::class,
                BookingStatus::Confirmed->value,
                BookingStatus::Cancelled->value,
                'cancelled the booking',
                ['status'],
            ],
            'booking restored from cancelled' => [
                Booking::class,
                BookingStatus::Cancelled->value,
                BookingStatus::Tentative->value,
                'restored the booking',
                ['status'],
            ],
            'booking returned to tentative from confirmed' => [
                Booking::class,
                BookingStatus::Confirmed->value,
                BookingStatus::Tentative->value,
                'returned the booking to tentative',
                ['status'],
            ],
            'booking tentative with unknown old status' => [
                Booking::class,
                null,
                BookingStatus::Tentative->value,
                null,
                [],
            ],
            'booking unchanged status' => [
                Booking::class,
                BookingStatus::Confirmed->value,
                BookingStatus::Confirmed->value,
                null,
                [],
            ],
            'booking enum instances' => [
                Booking::class,
                BookingStatus::Tentative,
                BookingStatus::Confirmed,
                'confirmed the booking',
                ['status'],
            ],
            'task started' => [
                Task::class,
                TaskStatus::NeedsAction->value,
                TaskStatus::InProcess->value,
                'started the task',
                ['status', 'started_at', 'completed_at'],
            ],
            'task completed' => [
                Task::class,
                TaskStatus::InProcess->value,
                TaskStatus::Completed->value,
                'completed the task',
                ['status', 'completed_at', 'started_at'],
            ],
            'task cancelled' => [
                Task::class,
                TaskStatus::NeedsAction->value,
                TaskStatus::Cancelled->value,
                'cancelled the task',
                ['status'],
            ],
            'task reopened from completed' => [
                Task::class,
                TaskStatus::Completed->value,
                TaskStatus::NeedsAction->value,
                'reopened the task',
                ['status', 'completed_at'],
            ],
            'task reopened from cancelled' => [
                Task::class,
                TaskStatus::Cancelled->value,
                TaskStatus::NeedsAction->value,
                'reopened the task',
                ['status', 'completed_at'],
            ],
            'task unchanged status' => [
                Task::class,
                TaskStatus::InProcess->value,
                TaskStatus::InProcess->value,
                null,
                [],
            ],
            'unrelated subject' => [
                Venue::class,
                'tentative',
                'confirmed',
                null,
                [],
            ],
            'null subject' => [
                null,
                'tentative',
                'confirmed',
                null,
                [],
            ],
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
     * @return array<string, array{0: ?string, 1: list<string>, 2: array{leadIn: string, listItems: list<string>, escapeLeadIn: bool}|null}>
     */
    public static function summarizeProvider(): array
    {
        return [
            'status only' => [
                'confirmed the booking',
                [],
                [
                    'leadIn' => 'confirmed the booking.',
                    'listItems' => [],
                    'escapeLeadIn' => true,
                ],
            ],
            'status with one additional clause' => [
                'confirmed the booking',
                ['set the **lead instructor** to **Phill Sparks**'],
                [
                    'leadIn' => 'confirmed the booking, and',
                    'listItems' => ['set the **lead instructor** to **Phill Sparks**'],
                    'escapeLeadIn' => true,
                ],
            ],
            'status with multiple additional clauses' => [
                'restored the booking',
                ['changed the **start**', 'updated the **team notes**'],
                [
                    'leadIn' => 'restored the booking, and',
                    'listItems' => ['changed the **start**', 'updated the **team notes**'],
                    'escapeLeadIn' => true,
                ],
            ],
            'no status and no clauses' => [
                null,
                [],
                null,
            ],
            'no status with single clause' => [
                null,
                ['set the **audience** to **Scouts**'],
                [
                    'leadIn' => 'set the **audience** to **Scouts**.',
                    'listItems' => [],
                    'escapeLeadIn' => false,
                ],
            ],
            'no status with multiple clauses' => [
                null,
                ['changed the **start**', 'changed the **end**'],
                [
                    'leadIn' => 'made some changes:',
                    'listItems' => ['changed the **start**', 'changed the **end**'],
                    'escapeLeadIn' => true,
                ],
            ],
        ];
    }
}
