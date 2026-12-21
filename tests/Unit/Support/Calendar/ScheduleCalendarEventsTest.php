<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Calendar;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskStatus;
use App\Models\Booking;
use App\Models\Task;
use App\Models\Team;
use App\Support\Calendar\ScheduleCalendarEvents;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduleCalendarEventsTest extends TestCase
{
    public function test_tentative_bookings_get_a_stripe_class(): void
    {
        $booking = new Booking(['status' => BookingStatus::Tentative]);

        $classes = ScheduleCalendarEvents::bookingClassNames($booking, BookingAttendeeStatus::Tentative);

        $this->assertContains('fc-event--tentative', $classes);
        $this->assertContains('fc-event--attendance-tentative', $classes);
        $this->assertContains('fc-event--booking', $classes);
    }

    public function test_incomplete_tasks_are_not_muted_on_the_calendar(): void
    {
        $open = new Task(['status' => TaskStatus::NeedsAction]);
        $inProcess = new Task(['status' => TaskStatus::InProcess]);
        $completed = new Task(['status' => TaskStatus::Completed]);

        $this->assertNotContains('fc-event--muted', ScheduleCalendarEvents::taskClassNames($open));
        $this->assertNotContains('fc-event--muted', ScheduleCalendarEvents::taskClassNames($inProcess));
        $this->assertContains('fc-event--muted', ScheduleCalendarEvents::taskClassNames($completed));
    }

    public function test_booking_tooltip_omits_team_when_it_matches_the_activity_title(): void
    {
        $team = new Team(['name' => 'Climbing']);
        $booking = new Booking([
            'activity_label' => 'Climbing',
            'status' => BookingStatus::Confirmed,
        ]);
        $booking->setRelation('team', $team);
        $booking->setRelation('venue', null);

        $rows = ScheduleCalendarEvents::bookingTooltipRows($booking);

        $this->assertSame(
            ['Climbing', 'Confirmed'],
            array_column($rows, 'text'),
        );

        $html = ScheduleCalendarEvents::bookingTooltipHtml($booking);

        $this->assertStringContainsString('fi-fc-event-tooltip', $html);
        $this->assertStringContainsString('Climbing', $html);
        $this->assertStringContainsString('Confirmed', $html);
        $this->assertStringContainsString('fi-fc-event-tooltip__icon', $html);
    }

    #[DataProvider('pastAttendeeStatusCases')]
    public function test_past_booking_attendee_status_maps_for_calendar_icons(
        PastBookingAttendeeStatus $past,
        BookingAttendeeStatus $expected,
    ): void {
        $this->assertSame(
            $expected,
            ScheduleCalendarEvents::bookingAttendeeStatus($past),
        );
    }

    /**
     * @return array<string, array{PastBookingAttendeeStatus, BookingAttendeeStatus}>
     */
    public static function pastAttendeeStatusCases(): array
    {
        return [
            'accepted' => [PastBookingAttendeeStatus::Accepted, BookingAttendeeStatus::Accepted],
            'tentative' => [PastBookingAttendeeStatus::Tentative, BookingAttendeeStatus::Tentative],
        ];
    }

    public function test_accepted_tasks_do_not_use_a_completed_tick_icon(): void
    {
        $open = new Task(['status' => TaskStatus::NeedsAction]);
        $completed = new Task(['status' => TaskStatus::Completed]);
        $inProcess = new Task(['status' => TaskStatus::InProcess]);

        $this->assertSame('☐', ScheduleCalendarEvents::taskLeadingIcon($open, TaskAttendeeStatus::Accepted));
        $this->assertSame('✓', ScheduleCalendarEvents::taskLeadingIcon($completed, TaskAttendeeStatus::Accepted));
        $this->assertSame('↻', ScheduleCalendarEvents::taskLeadingIcon($inProcess, TaskAttendeeStatus::Accepted));
        $this->assertSame(
            '<span class="fi-fc-event-leading-icon" aria-hidden="true">☐</span> Re-lay Slabs',
            ScheduleCalendarEvents::titleWithLeadingIcon('Re-lay Slabs', '☐'),
        );
        $this->assertSame(
            '<span class="fi-fc-event-leading-icon" aria-hidden="true">✓</span> Climbing'
            .'<div class="fi-fc-event-subtitle">Fox Coverts</div>',
            ScheduleCalendarEvents::eventTitleHtml('Climbing', '✓', 'Fox Coverts'),
        );
        $this->assertSame(
            'Climbing',
            ScheduleCalendarEvents::eventTitleHtml('Climbing'),
        );
    }
}
