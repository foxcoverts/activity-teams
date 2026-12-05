<?php

namespace Tests\Feature;

use App\Actions\RespondToBookingAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\InboxAction;
use App\Enums\TaskAttendeeStatus;
use App\Filament\Member\Resources\Inbox\Pages\ListNotifications;
use App\Livewire\NotificationCentre;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\BookingInvitationNotification;
use App\Notifications\TaskInvitationNotification;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class InboxInvitationCentreTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_invitation_rows_collapse_and_clear_on_response(): void
    {
        $attendee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $booking->attendees()->attach($attendee->getKey(), [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        $booking->load('attendees');

        $attendee->notify(new BookingInvitationNotification($booking));
        $attendee->notify(new BookingInvitationNotification($booking));

        $this->assertSame(1, $attendee->notifications()->count());
        $row = $attendee->notifications()->first();
        $this->assertSame(BookingInvitationNotification::class, $row->type);
        $this->assertStringContainsString($booking->display_name, $row->title());
        $this->assertStringStartsWith('You’re invited to ', $row->title());
        $this->assertStringContainsString((string) $booking->venue?->name, $row->body());
        $this->assertTrue($row->hasAction(InboxAction::BookingRespond));
        $this->assertNull($row->read_at);

        $row->markReadForDelivery();
        $attendee->notify(new BookingInvitationNotification($booking));

        $this->assertSame(1, $attendee->notifications()->count());
        $row = $attendee->notifications()->first();
        $this->assertNull($row->read_at);
        $this->assertNull($row->digest_notified_at);

        $attendee->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => BookingInvitationNotification::class,
            'data' => $row->data,
            'read_at' => now(),
            'digest_notified_at' => now(),
        ]);
        $this->assertSame(2, $attendee->notifications()->count());
        $attendee->notify(new BookingInvitationNotification($booking));
        $this->assertSame(1, $attendee->notifications()->count());
        $row = $attendee->notifications()->first();

        Filament::setCurrentPanel('member');
        $this->actingAs($attendee);

        Livewire::test(NotificationCentre::class)
            ->call('toggle')
            ->assertSee($row->title())
            ->assertSee($row->body())
            ->assertSee('Can help');

        (new RespondToBookingAction($booking->fresh(['attendees'])))(
            $attendee,
            BookingAttendeeStatus::Accepted,
        );

        $this->assertNotNull($row->fresh()->read_at);
        $this->assertNotNull($row->fresh()->digest_notified_at);

        Livewire::test(NotificationCentre::class)
            ->call('toggle')
            ->call('setTab', 'all')
            ->assertSee($row->title())
            ->assertSee('Can help')
            ->assertDontSeeHtml("bookingRespondMount('{$row->getKey()}', 'yes')")
            ->callAction(TestAction::make('inboxChangeRespondNo')->arguments([
                'notification' => $row->getKey(),
            ]));

        $this->assertSame(
            BookingAttendeeStatus::Declined,
            $booking->fresh()->attendees()->find($attendee)->attendance->status,
        );
    }

    public function test_inbox_list_shows_respond_actions_under_the_notice(): void
    {
        $attendee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $booking->attendees()->attach($attendee->getKey(), [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        $booking->load('attendees');
        $attendee->notify(new BookingInvitationNotification($booking));
        $row = $attendee->notifications()->first();

        Filament::setCurrentPanel('member');
        $this->actingAs($attendee);

        Livewire::test(ListNotifications::class)
            ->assertSee($row->title())
            ->assertSeeHtml('mountTableAction(\'inboxRespondYes\'')
            ->assertSee('Can help')
            ->callAction(TestAction::make('inboxRespondYes')->table($row));

        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->fresh()->attendees()->find($attendee)->attendance->status,
        );
        $this->assertNotNull($row->fresh()->read_at);

        Livewire::test(ListNotifications::class)
            ->assertSee($row->title())
            ->assertSee('Can help')
            ->assertDontSeeHtml('mountTableAction(\'inboxRespondYes\'')
            ->callAction(TestAction::make('inboxChangeRespondMaybe')->arguments([
                'notification' => $row->getKey(),
            ]));

        $this->assertSame(
            BookingAttendeeStatus::Tentative,
            $booking->fresh()->attendees()->find($attendee)->attendance->status,
        );
    }

    public function test_removing_an_attendee_clears_their_invitation_notice_and_blocks_respond(): void
    {
        $attendee = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $booking->attendees()->attach($attendee->getKey(), [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
        ]);
        $booking->load('attendees');
        $attendee->notify(new BookingInvitationNotification($booking));
        $row = $attendee->notifications()->first();

        $this->assertNull($row->read_at);

        $booking->attendees()->detach($attendee->getKey());

        $row->refresh();
        $this->assertNotNull($row->read_at);
        $this->assertNotNull($row->digest_notified_at);
        $this->assertNull($booking->fresh()->attendees()->find($attendee));

        Filament::setCurrentPanel('member');
        $this->actingAs($attendee);

        Livewire::test(NotificationCentre::class)
            ->call('toggle')
            ->assertDontSee('Can help');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('You are not on this booking.');

        (new RespondToBookingAction($booking->fresh(['attendees'])))(
            $attendee,
            BookingAttendeeStatus::Accepted,
        );
    }

    public function test_task_invitation_title_and_change_response_group(): void
    {
        $team = Team::factory()->withTasks()->create();
        $assignee = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->create([
            'summary' => 'Restock chalk',
            'due_at' => now()->addDays(3)->seconds(0),
        ]);
        TaskAttendance::query()->create([
            'task_id' => $task->getKey(),
            'user_id' => $assignee->getKey(),
            'status' => TaskAttendeeStatus::NeedsAction,
        ]);

        $assignee->notify(new TaskInvitationNotification($task->fresh(['team'])));
        $row = $assignee->notifications()->first();

        $this->assertSame(TaskInvitationNotification::class, $row->type);
        $this->assertSame('Assignment: Restock chalk', $row->title());
        $this->assertSame('Can you take this task?', $row->body());
        $this->assertTrue($row->hasAction(InboxAction::TaskRespond));
        $this->assertNull($row->read_at);

        Filament::setCurrentPanel('member');
        $this->actingAs($assignee);

        Livewire::test(ListNotifications::class)
            ->assertSee($row->title())
            ->assertSeeHtml('mountTableAction(\'inboxRespondTaskAccepted\'')
            ->assertSee('Accept')
            ->assertSee('Decline')
            ->callAction(TestAction::make('inboxRespondTaskAccepted')->table($row));

        $this->assertSame(
            TaskAttendeeStatus::Accepted,
            $task->fresh()->attendance?->status,
        );
        $this->assertNotNull($row->fresh()->read_at);

        Livewire::test(ListNotifications::class)
            ->assertSee($row->title())
            ->assertSee('Accepted')
            ->assertDontSeeHtml('mountTableAction(\'inboxRespondTaskAccepted\'')
            ->assertSeeHtml('mountAction(\'inboxChangeRespondTaskDeclined\'')
            ->assertSeeHtml('\u0022notification\u0022:\u0022'.$row->getKey().'\u0022')
            ->assertActionVisible(TestAction::make('inboxChangeRespondTaskDeclined')->arguments([
                'notification' => $row->getKey(),
            ]))
            ->assertActionHidden(TestAction::make('inboxChangeRespondTaskAccepted')->arguments([
                'notification' => $row->getKey(),
            ]))
            ->callAction(TestAction::make('inboxChangeRespondTaskDeclined')->arguments([
                'notification' => $row->getKey(),
            ]));

        $this->assertSame(
            TaskAttendeeStatus::Declined,
            $task->fresh()->attendance?->status,
        );

        Livewire::test(NotificationCentre::class)
            ->call('toggle')
            ->call('setTab', 'all')
            ->assertSee($row->title())
            ->assertSee('Declined')
            ->assertDontSeeHtml("taskRespondMount('{$row->getKey()}', 'accepted')")
            ->assertActionVisible(TestAction::make('inboxChangeRespondTaskAccepted')->arguments([
                'notification' => $row->getKey(),
            ]))
            ->assertActionHidden(TestAction::make('inboxChangeRespondTaskDeclined')->arguments([
                'notification' => $row->getKey(),
            ]))
            ->callAction(TestAction::make('inboxChangeRespondTaskAccepted')->arguments([
                'notification' => $row->getKey(),
            ]));

        $this->assertSame(
            TaskAttendeeStatus::Accepted,
            $task->fresh()->attendance?->status,
        );
    }
}
