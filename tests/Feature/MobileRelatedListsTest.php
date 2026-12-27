<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AssignTaskAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\TaskAttendeeStatus;
use App\Models\Booking;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class MobileRelatedListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendee_sees_related_bookings_and_tasks_on_the_phone(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        [$member, $team, $booking] = $this->memberBooking();
        $related = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-11-20 09:30:00',
            'end_at' => '2026-11-20 11:30:00',
            'group_name' => 'Sunday camp',
        ]);
        $booking->relate($related);
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Check ropes']);
        $booking->attachTask($task);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml(__('Tasks (1)'))
            ->assertSeeHtml('Check ropes')
            ->assertSeeHtml('href="'.route('mobile.task', ['task' => $task, 'from' => $booking->getKey()]).'"')
            ->assertSeeHtml(__('Mark complete'))
            ->assertSeeHtml(__('Related bookings (1)'))
            ->assertSeeHtml($related->relatedLabel())
            ->assertSeeHtml('href="'.route('mobile.booking', $related).'"');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.tasks.items.0.id', (string) $task->getKey())
            ->assertJsonPath('booking.tasks.items.0.url', route('mobile.task', ['task' => $task, 'from' => $booking->getKey()]))
            ->assertJsonPath('booking.tasks.items.0.data_url', route('mobile.data.task', $task))
            ->assertJsonPath('booking.tasks.items.0.can_warm', true)
            ->assertJsonPath('booking.tasks.items.0.can_complete', true)
            ->assertJsonPath('booking.related_bookings.items.0.url', route('mobile.booking', $related));
    }

    public function test_a_teammates_task_shows_their_avatar_instead_of_a_complete_control(): void
    {
        [$member, $team, $booking] = $this->memberBooking();
        $manager = User::factory()->teamManager($team)->create();
        $teammate = User::factory()->teamMember($team)->create(['name' => 'Alex Assignee']);
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Fit pads']);
        $booking->attachTask($task);
        resolve(AssignTaskAction::class)($task, $teammate, $manager, invite: false);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSee('Fit pads')
            ->assertSeeHtml('alt="'.__('Assigned to :name', ['name' => 'Alex Assignee']).'"')
            ->assertDontSeeHtml(__('Mark complete'));

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.tasks.items.0.can_complete', false)
            ->assertJsonPath('booking.tasks.items.0.assignee_name', 'Alex Assignee')
            ->assertJsonPath('booking.tasks.items.0.assigned_to_viewer', false)
            ->assertJsonPath('booking.tasks.items.0.assignee_avatar_url', Avatars::userUrl($teammate->fresh(), 64));
    }

    public function test_lead_sees_the_same_related_lists(): void
    {
        [$member, $team, $booking] = $this->memberBooking();
        $booking->forceFill(['lead_instructor_id' => $member->getKey(), 'requires_lead_instructor' => true])->save();
        $related = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->relate($related);

        $this->actingAs($member)
            ->getJson(route('mobile.data.booking', $booking->fresh()))
            ->assertOk()
            ->assertJsonPath('booking.related_bookings.items.0.id', (string) $related->getKey());
    }

    public function test_a_guest_who_is_not_a_member_sees_related_bookings_but_no_tasks(): void
    {
        $team = Team::factory()->withTasks()->create();
        $guest = User::factory()->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $related = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($guest->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $related->attendees()->attach($guest->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->relate($related);
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Member only task']);
        $booking->attachTask($task);

        $this->actingAs($guest);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml($related->relatedLabel())
            ->assertDontSeeHtml('Member only task')
            ->assertDontSeeHtml('data-mobile-booking-tasks');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.tasks', null)
            ->assertJsonPath('booking.related_bookings.items.0.id', (string) $related->getKey());
    }

    public function test_a_related_booking_the_viewer_cannot_open_is_omitted(): void
    {
        [$member, $team, $booking] = $this->memberBooking();
        $hidden = Booking::factory()->forTeam($team)->create([
            'status' => BookingStatus::Tentative,
        ]);
        $booking->relate($hidden);

        $this->actingAs($member)
            ->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.related_bookings', null);
    }

    public function test_a_suspended_member_cannot_read_the_booking_payload(): void
    {
        [, $team, $booking] = $this->memberBooking();
        $suspended = User::factory()->teamMember($team)->suspended()->create();
        $booking->attendees()->attach($suspended->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($suspended)
            ->getJson(route('mobile.data.booking', $booking))
            ->assertForbidden();
    }

    public function test_completing_a_task_from_a_booking_row_returns_to_the_booking(): void
    {
        [$member, $team, $booking] = $this->memberBooking();
        $manager = User::factory()->teamManager($team)->create();
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Pack helmets']);
        $booking->attachTask($task);
        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);

        $this->actingAs($member)
            ->from(route('mobile.booking', $booking))
            ->post(route('mobile.task.complete', $task))
            ->assertRedirect(route('mobile.booking', $booking));

        $this->assertTrue($task->fresh()->isComplete());
    }

    public function test_opening_a_task_from_a_booking_returns_to_that_booking(): void
    {
        [$member, $team, $booking] = $this->memberBooking();
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Fit pads']);
        $booking->attachTask($task);

        $this->actingAs($member)
            ->get(route('mobile.task', ['task' => $task, 'from' => $booking->getKey()]))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.booking', $booking).'"');
    }

    public function test_task_related_bookings_hide_past_until_show_past(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $future = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-11-20 09:30:00',
            'end_at' => '2026-11-20 11:30:00',
            'group_name' => 'Future camp',
        ]);
        $past = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-11-10 09:30:00',
            'end_at' => '2026-11-10 11:30:00',
            'group_name' => 'Past camp',
        ]);
        $task->attachBooking($future);
        $task->attachBooking($past);

        $this->actingAs($member);

        $this->get(route('mobile.task', $task))
            ->assertOk()
            ->assertSeeHtml($future->relatedLabel())
            ->assertSeeHtml('data-mobile-past-booking hidden')
            ->assertSeeHtml(__('Show past'));

        $this->getJson(route('mobile.data.task', $task))
            ->assertOk()
            ->assertJsonPath('task.related_bookings.hidden_past_count', 1)
            ->assertJsonPath('task.related_bookings.items.0.id', (string) $future->getKey())
            ->assertJsonPath('task.related_bookings.items.0.past', false)
            ->assertJsonPath('task.related_bookings.items.1.id', (string) $past->getKey())
            ->assertJsonPath('task.related_bookings.items.1.past', true)
            ->assertJsonPath('task.related_bookings.items.1.url', route('mobile.booking', $past));
    }

    public function test_an_overdue_task_assigned_to_the_viewer_opens_the_tasks_section(): void
    {
        [$member, $team, $booking] = $this->memberBooking();
        $manager = User::factory()->teamManager($team)->create();
        $task = Task::factory()->forTeam($team)->create([
            'summary' => 'Overdue pads',
            'due_at' => now()->subDay(),
        ]);
        $booking->attachTask($task);
        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);
        $task->attendance()->update(['status' => TaskAttendeeStatus::Accepted->value]);

        $this->actingAs($member)
            ->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-booking-tasks open')
            ->assertSeeHtml(__('Tasks (1), 1 overdue'));
    }

    /**
     * @return array{0: User, 1: Team, 2: Booking}
     */
    private function memberBooking(): array
    {
        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        return [$member, $team, $booking];
    }
}
