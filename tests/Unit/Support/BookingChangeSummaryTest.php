<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Support\BookingChangeSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BookingChangeSummaryTest extends TestCase
{
    public function test_venue_and_same_day_start_time_change_labels_time_not_date(): void
    {
        $summary = new BookingChangeSummary(
            $this->booking([
                'start_at' => '2026-10-17 09:00:00',
                'end_at' => '2026-10-17 10:00:00',
                'timezone' => 'Europe/London',
            ]),
            ['venue_id', 'start_at'],
            [
                'start_at' => '2026-10-17 08:00:00',
                'end_at' => '2026-10-17 10:00:00',
                'timezone' => 'Europe/London',
            ],
        );

        $this->assertSame([__('Venue'), __('Time')], $summary->labels());
        $this->assertSame(__('Venue').' and '.__('Time'), $summary->summary());
        $this->assertSame(' '.__('(changed)'), $summary->suffix('venue_id'));
        $this->assertSame('', $summary->suffix('activity_id'));
        $this->assertNotContains(__('Date'), $summary->scheduleLabels());
        $this->assertContains(__('Time'), $summary->scheduleLabels());
    }

    public function test_activity_and_venue_join_in_summary(): void
    {
        $summary = new BookingChangeSummary(
            $this->booking(),
            ['activity_id', 'venue_id'],
            null,
        );

        $this->assertSame([__('Activity'), __('Venue')], $summary->labels());
        $this->assertSame(__('Activity').' and '.__('Venue'), $summary->summary());
    }

    public function test_activity_id_or_label_share_one_activity_suffix(): void
    {
        $fromId = new BookingChangeSummary($this->booking(), ['activity_id'], null);
        $fromLabel = new BookingChangeSummary($this->booking(), ['activity_label'], null);
        $neither = new BookingChangeSummary($this->booking(), ['venue_id'], null);

        $this->assertSame(' '.__('(changed)'), $fromId->suffix('activity_id'));
        $this->assertSame(' '.__('(changed)'), $fromLabel->suffix('activity_id'));
        $this->assertSame('', $neither->suffix('activity_id'));
    }

    public function test_multi_day_schedule_uses_start_and_end_labels(): void
    {
        $summary = new BookingChangeSummary(
            $this->booking([
                'start_at' => '2026-10-17 09:00:00',
                'end_at' => '2026-10-18 10:00:00',
                'timezone' => 'UTC',
            ]),
            ['start_at', 'end_at'],
            [
                'start_at' => '2026-10-16 09:00:00',
                'end_at' => '2026-10-17 10:00:00',
                'timezone' => 'UTC',
            ],
        );

        $this->assertSame([__('Start'), __('End')], $summary->scheduleLabels());
    }

    public function test_date_change_on_same_times_labels_date_only(): void
    {
        $summary = new BookingChangeSummary(
            $this->booking([
                'start_at' => '2026-10-18 09:00:00',
                'end_at' => '2026-10-18 11:00:00',
                'timezone' => 'UTC',
            ]),
            ['start_at', 'end_at'],
            [
                'start_at' => '2026-10-17 09:00:00',
                'end_at' => '2026-10-17 11:00:00',
                'timezone' => 'UTC',
            ],
        );

        $this->assertSame([__('Date')], $summary->scheduleLabels());
    }

    public function test_empty_changes_yield_null_summary(): void
    {
        $summary = new BookingChangeSummary($this->booking(), [], null);

        $this->assertSame([], $summary->labels());
        $this->assertNull($summary->summary());
    }

    #[DataProvider('statusLabelCases')]
    public function test_status_label(BookingStatus $status, string $expected): void
    {
        $summary = new BookingChangeSummary(
            $this->booking(['status' => $status]),
            ['status'],
            null,
        );

        $this->assertSame($expected, $summary->statusLabel());
    }

    /**
     * @return \Iterator<string, array{BookingStatus, string}>
     */
    public static function statusLabelCases(): \Iterator
    {
        yield 'confirmed' => [BookingStatus::Confirmed, 'Confirmed'];
        yield 'tentative' => [BookingStatus::Tentative, 'Tentative'];
        yield 'cancelled' => [BookingStatus::Cancelled, 'Cancelled'];
    }

    public function test_lead_instructor_name_from_relation(): void
    {
        $booking = $this->booking();
        $booking->setRelation('leadInstructor', new User(['name' => 'Casey Lead']));

        $summary = new BookingChangeSummary($booking, ['lead_instructor_id'], null);

        $this->assertSame('Casey Lead', $summary->leadInstructorName());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function booking(array $attributes = []): Booking
    {
        return new Booking(array_merge([
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 11:00:00',
            'timezone' => 'Europe/London',
            'status' => BookingStatus::Tentative,
        ], $attributes));
    }
}
