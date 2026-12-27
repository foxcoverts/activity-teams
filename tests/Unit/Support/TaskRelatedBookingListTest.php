<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\TaskRelatedBookingList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class TaskRelatedBookingListTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_upcoming_keeps_todays_booking_and_hides_cancelled_or_ended_before_today(): void
    {
        Date::setTestNow(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $today = new Booking;
        $today->status = BookingStatus::Confirmed;
        $today->end_at = Date::parse('2026-11-15 09:00:00', 'Europe/London');

        $ended = new Booking;
        $ended->status = BookingStatus::Confirmed;
        $ended->end_at = Date::parse('2026-11-14 18:00:00', 'Europe/London');

        $cancelled = new Booking;
        $cancelled->status = BookingStatus::Cancelled;
        $cancelled->end_at = Date::parse('2026-11-16 18:00:00', 'Europe/London');

        $this->assertTrue(TaskRelatedBookingList::upcoming($today));
        $this->assertFalse(TaskRelatedBookingList::upcoming($ended));
        $this->assertFalse(TaskRelatedBookingList::upcoming($cancelled));
    }

    public function test_it_lists_viewable_bookings_with_upcoming_first(): void
    {
        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $future = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addHours(2),
        ]);
        $past = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->subDays(5),
            'end_at' => now()->subDays(5)->addHours(2),
        ]);
        $hidden = Booking::factory()->forTeam($team)->create([
            'status' => BookingStatus::Tentative,
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHours(2),
        ]);
        $task->attachBooking($past);
        $task->attachBooking($future);
        $task->attachBooking($hidden);

        $visible = TaskRelatedBookingList::visibleFor($task, $member);

        $this->assertSame([$future->getKey(), $past->getKey()], $visible->pluck('id')->all());
    }
}
