<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\Booking;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\BookingTaskList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BookingTaskListTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_viewable_tasks_in_list_order(): void
    {
        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $later = Task::factory()->forTeam($team)->create([
            'summary' => 'Later pads',
            'due_at' => now()->addDays(2),
            'priority' => 5,
        ]);
        $sooner = Task::factory()->forTeam($team)->create([
            'summary' => 'Sooner ropes',
            'due_at' => now()->addDay(),
            'priority' => 5,
        ]);
        $booking->attachTask($later);
        $booking->attachTask($sooner);

        $visible = BookingTaskList::visibleFor($booking, $member);

        $this->assertSame([$sooner->getKey(), $later->getKey()], $visible->pluck('id')->all());
    }

    public function test_a_guest_who_is_not_a_member_sees_no_tasks(): void
    {
        $team = Team::factory()->withTasks()->create();
        $guest = User::factory()->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Hidden from guests']);
        $booking->attendees()->attach($guest->getKey(), ['status' => 'accepted']);
        $booking->attachTask($task);

        $this->assertTrue(BookingTaskList::visibleFor($booking, $guest)->isEmpty());
    }
}
