<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AssignTaskAction;
use App\Actions\RespondToTaskAssigneeAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\CalendarMethod;
use App\Enums\InboundMailOutcome;
use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Enums\MembershipRole;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskStatus;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Support\Forms\EnumSelect;
use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Support\Tables\PersonColumn;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Filament\Teams\Resources\Tasks\Pages\EditTask;
use App\Filament\Teams\Resources\Tasks\Pages\ListTasks;
use App\Filament\Teams\Resources\Tasks\Pages\ViewTask;
use App\Jobs\SendTaskNotification;
use App\Livewire\TaskAssigneePanel;
use App\Mail\TaskChangedMail;
use App\Mail\TaskInviteMail;
use App\Models\Booking;
use App\Models\InboundMail;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\TaskHeldNotification;
use App\Support\Avatars;
use App\Support\InboundMailAddress;
use App\Support\MailPreference;
use App\Support\TaskIcsFactory;
use App\Support\TaskMailThread;
use App\Support\TaskNotificationWindow;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class TaskAssigneeTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_mail_subject_omits_missing_due_date_and_venue(): void
    {
        $team = Team::factory()->withTasks()->create();
        $venue = Venue::factory()->create(['name' => 'Fox Coverts Campsite']);
        $team->addVenue($venue);

        $withNeither = Task::factory()->forTeam($team)->create([
            'summary' => 'Task 4',
            'venue_id' => null,
            'due_at' => null,
        ]);
        $this->assertSame('Assignment: Task 4', TaskMailThread::subject($withNeither, 'Assignment'));

        $withVenue = Task::factory()->forTeam($team)->create([
            'summary' => 'Task 4',
            'venue_id' => $venue->id,
            'due_at' => null,
        ]);
        $this->assertSame(
            'Assignment: Task 4 at Fox Coverts Campsite',
            TaskMailThread::subject($withVenue->fresh(['venue']), 'Assignment'),
        );

        $dueAt = now()->seconds(0)->addDays(2);
        $withDue = Task::factory()->forTeam($team)->create([
            'summary' => 'Task 4',
            'venue_id' => null,
            'due_at' => $dueAt,
        ]);
        $this->assertSame(
            'Assignment: Task 4, due '.localDate($dueAt, config('app.timezone'))->isoFormat('ddd D MMM YYYY HH:mm'),
            TaskMailThread::subject($withDue, 'Assignment'),
        );
    }

    public function test_manager_can_assign_and_invite_mail_includes_attendee_partstat(): void
    {
        Mail::fake();
        Queue::fake();

        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        resolve(AssignTaskAction::class)($task, $member, $manager);

        $task->refresh();
        $this->assertTrue($task->isAssignedTo($member));
        $this->assertSame(TaskAttendeeStatus::NeedsAction, $task->attendance?->status);

        $this->handlePushed(SendTaskNotification::class);

        Mail::assertSent(TaskInviteMail::class, function (TaskInviteMail $mail) use ($member, $task): bool {
            if (! $mail->hasTo($member->email)) {
                return false;
            }

            $html = $mail->render();
            $ics = resolve(TaskIcsFactory::class)->make(
                [$task->fresh(['attendance', 'bookings', 'venue'])],
                $task->summary,
                method: CalendarMethod::Request,
                forAssignee: $member,
                rsvp: true,
            );

            return str_contains($html, "You've been invited to complete a team task.")
                && str_contains($html, 'Can you take this task?')
                && str_contains($html, 'Accept')
                && str_contains($html, 'Decline')
                && str_contains($html, 'Not started')
                && ! str_contains($html, 'Maybe')
                && str_contains($ics, 'BEGIN:VTODO')
                && str_contains($ics, 'ATTENDEE')
                && str_contains($ics, 'PARTSTAT=NEEDS-ACTION')
                && ! str_contains($ics, 'RELATED-TO');
        });
    }

    public function test_accepted_assignment_mail_uses_assigned_copy_and_view_response(): void
    {
        Mail::fake();
        Queue::fake();

        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);
        $task->refresh();

        // Force an invite-style send against an already-accepted row (e.g. refresh).
        TaskNotificationWindow::push($task, TaskNotificationWindow::INVITE, assigneeUserId: (string) $member->id);

        $this->handlePushed(SendTaskNotification::class);

        Mail::assertSent(TaskInviteMail::class, function (TaskInviteMail $mail) use ($member): bool {
            if (! $mail->hasTo($member->email)) {
                return false;
            }

            $html = $mail->render();

            return str_contains($html, 'You have been assigned a team task.')
                && str_contains($html, 'View response')
                && ! str_contains($html, 'Can you take this task?');
        });
    }

    public function test_task_update_mail_highlights_changed_fields(): void
    {
        Mail::fake();
        Queue::fake();

        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);
        Queue::fake();

        $task->summary = 'Replace crash pads';
        $task->save();
        $task->notifyAssigneeUpdated(['summary']);

        $this->handlePushed(SendTaskNotification::class);

        Mail::assertSent(TaskChangedMail::class, function (TaskChangedMail $mail) use ($member): bool {
            if (! $mail->hasTo($member->email)) {
                return false;
            }

            $html = $mail->render();

            return str_contains($html, 'A task assigned to you has changed.')
                && str_contains($html, 'Changes')
                && str_contains($html, 'Summary')
                && str_contains($html, 'Replace crash pads')
                && str_contains($html, '(changed)');
        });
    }

    public function test_assignee_completing_their_own_task_does_not_email_themselves(): void
    {
        Mail::fake();
        Queue::fake();

        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);
        Queue::fake();

        $this->actingAs($member);

        $task->fresh()->markCompleted();

        $this->assertTrue($task->fresh()->isComplete());

        $this->handlePushed(SendTaskNotification::class);

        Mail::assertNotSent(TaskChangedMail::class);
        $this->assertSame(0, $member->fresh()->unreadNotifications()->count());
    }

    public function test_task_update_with_calendar_channel_sends_mail_without_held_inbox(): void
    {
        Mail::fake();
        Queue::fake();

        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);
        $task->refresh()->markCalendarChannel($member);
        Queue::fake();

        $this->actingAs($manager);

        $task->summary = 'Replace crash pads';
        $task->save();
        $task->notifyAssigneeUpdated(['summary']);

        $this->handlePushed(SendTaskNotification::class);

        Mail::assertSent(TaskChangedMail::class, fn (TaskChangedMail $mail): bool => $mail->hasTo($member->email));
        $this->assertFalse(
            $member->notifications()->where('type', TaskHeldNotification::class)->exists(),
        );
    }

    public function test_manager_completing_an_assigned_task_still_emails_the_assignee(): void
    {
        Mail::fake();
        Queue::fake();

        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);
        Queue::fake();

        $this->actingAs($manager);

        $task->fresh()->markCompleted();

        $this->handlePushed(SendTaskNotification::class);

        Mail::assertSent(TaskChangedMail::class, fn (TaskChangedMail $mail): bool => $mail->hasTo($member->email));
    }

    public function test_adding_without_invite_marks_accepted_and_sends_no_mail(): void
    {
        Mail::fake();
        Queue::fake();

        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);

        $task->refresh();
        $this->assertTrue($task->isAssignedTo($member));
        $this->assertSame(TaskAttendeeStatus::Accepted, $task->attendance?->status);
        Queue::assertNotPushed(SendTaskNotification::class);
        Mail::assertNothingSent();
    }

    public function test_only_assignee_or_manager_can_complete_when_assigned(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $assignee, 'task' => $task] = $this->taskContext();
        $other = User::factory()->teamMember($team)->create();

        resolve(AssignTaskAction::class)($task, $assignee, $manager);

        $this->assertTrue($assignee->can('complete', $task->fresh()));
        $this->assertTrue($manager->can('complete', $task->fresh()));
        $this->assertFalse($other->can('complete', $task->fresh()));
    }

    public function test_system_admin_without_membership_cannot_complete_a_task(): void
    {
        ['task' => $task] = $this->taskContext();
        $admin = User::factory()->systemAdmin()->create();

        $this->assertFalse($admin->can('complete', $task));
    }

    public function test_system_admin_who_manages_the_team_can_still_complete(): void
    {
        ['team' => $team, 'task' => $task] = $this->taskContext();
        $adminManager = User::factory()->systemAdmin()->create();
        $team->grant($adminManager, MembershipRole::Manager);

        $this->assertTrue($adminManager->can('complete', $task));
    }

    public function test_person_url_falls_back_to_admin_when_subject_left_the_team(): void
    {
        ['team' => $team, 'manager' => $manager] = $this->taskContext();
        $manager->forceFill(['is_system_admin' => true])->save();
        $former = User::factory()->teamMember($team)->create();
        $team->members()->detach($former->id);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $this->assertNull(MemberResource::viewUrlFor($former, $team));

        $url = MemberResource::personUrlFor($former, $team);

        $this->assertNotNull($url);
        $this->assertSame(
            UserResource::getUrl('view', ['record' => $former], panel: 'admin'),
            $url,
        );
    }

    public function test_unassigned_tasks_remain_collaboratively_completable(): void
    {
        ['member' => $member, 'task' => $task] = $this->taskContext();

        $this->assertTrue($member->can('complete', $task));
    }

    public function test_inbound_completed_reply_completes_the_task(): void
    {
        Mail::fake();

        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        resolve(AssignTaskAction::class)($task, $member, $manager);
        $task->refresh();

        $this->postTaskCalendar($task, $member, 'REPLY', 'COMPLETED', (int) $task->sequence)
            ->assertOk();

        $task->refresh();
        $this->assertSame(TaskAttendeeStatus::Completed, $task->attendance?->status);
        $this->assertSame(TaskStatus::Completed, $task->status);
        $this->assertTrue($task->assigneeHasCalendarChannel());
        // Completing bumps SEQUENCE, so the inbound copy is treated as stale and resent.
        $this->assertContains(
            InboundMail::query()->first()?->outcome,
            [InboundMailOutcome::Applied, InboundMailOutcome::Resent],
        );
    }

    public function test_inbound_accepted_reply_only_updates_partstat(): void
    {
        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        resolve(AssignTaskAction::class)($task, $member, $manager);
        $task->refresh();

        $this->postTaskCalendar($task, $member, 'REPLY', 'ACCEPTED', (int) $task->sequence)
            ->assertOk();

        $task->refresh();
        $this->assertSame(TaskAttendeeStatus::Accepted, $task->attendance?->status);
        $this->assertSame(TaskStatus::NeedsAction, $task->status);
    }

    public function test_rota_includes_assigned_tasks_until_the_assignee_declines(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        $member->forceFill(['feed_token' => User::generateToken()])->save();

        resolve(AssignTaskAction::class)($task, $member, $manager);
        resolve(RespondToTaskAssigneeAction::class)(
            $task->fresh(),
            $member,
            TaskAttendeeStatus::Accepted,
            actor: $manager,
        );

        $needsAction = Task::factory()->forTeam($team)->create(['summary' => 'Pending invite']);
        resolve(AssignTaskAction::class)($needsAction, $member, $manager);

        $declined = Task::factory()->forTeam($team)->create(['summary' => 'Declined invite']);
        resolve(AssignTaskAction::class)($declined, $member, $manager);
        resolve(RespondToTaskAssigneeAction::class)(
            $declined->fresh(),
            $member,
            TaskAttendeeStatus::Declined,
            actor: $manager,
        );

        $booking = Booking::factory()->forTeam($team)->create();
        $booking->attendees()->attach($member->id, [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $response = $this->actingAs($member)
            ->get(route('booking.rota.ics', $member));

        $response->assertOk();

        $body = $response->content();

        $this->assertStringContainsString('BEGIN:VEVENT', $body);
        $this->assertStringContainsString('BEGIN:VTODO', $body);
        $this->assertStringContainsString($task->summary, $body);
        $this->assertStringContainsString('Pending invite', $body);
        $this->assertStringNotContainsString('Declined invite', $body);
    }

    public function test_task_mail_preference_blocks_invite_without_calendar_channel(): void
    {
        Mail::fake();
        Queue::fake();

        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        MailPreference::save($member, MailGroup::Tasks, [
            MailChannel::TasksMail->value => '0',
        ]);

        resolve(AssignTaskAction::class)($task, $member, $manager);

        $this->handlePushed(SendTaskNotification::class);

        Mail::assertNotSent(TaskInviteMail::class);
    }

    public function test_task_timeline_uses_natural_assignee_response_wording(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        resolve(AssignTaskAction::class)($task, $member, $manager);
        resolve(RespondToTaskAssigneeAction::class)(
            $task->fresh(),
            $member,
            TaskAttendeeStatus::Accepted,
            actor: $manager,
        );

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSee('View as member')
            ->assertSee('invited')
            ->assertSee('recorded')
            ->assertSee('Accepted');

        resolve(RespondToTaskAssigneeAction::class)(
            $task->fresh(),
            $member,
            TaskAttendeeStatus::Declined,
            actor: $member,
        );

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSee('declined the assignment');
    }

    public function test_members_do_not_see_task_invite_events_and_see_friendly_overrides(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        $onlooker = User::factory()->teamMember($team)->create(['name' => 'Onlooker']);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        resolve(AssignTaskAction::class)($task, $member, $manager);
        resolve(RespondToTaskAssigneeAction::class)(
            $task->fresh(),
            $member,
            TaskAttendeeStatus::Accepted,
            actor: $manager,
        );

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSee('invited')
            ->assertSee('recorded')
            ->assertSee('Accepted')
            ->call('toggleTimelineAudience')
            ->assertSet('timelineAsMember', true)
            ->assertSee('Viewing as member')
            ->assertDontSee('invited');

        $this->actingAs($member);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertDontSee('invited')
            ->assertSee('recorded that you accepted')
            ->assertDontSee('View as member');

        $this->actingAs($onlooker);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertDontSee('invited')
            ->assertSee('accepted the assignment')
            ->assertDontSee('recorded');
    }

    public function test_assignee_panel_is_hidden_for_members_when_unassigned(): void
    {
        ['manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();

        $this->assertFalse(TaskAssigneePanel::shouldShowPanel($task, $member));
        $this->assertTrue(TaskAssigneePanel::shouldShowPanel($task, $manager));

        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);

        $this->assertTrue(TaskAssigneePanel::shouldShowPanel($task->fresh(), $member));
        $this->assertTrue(TaskAssigneePanel::shouldShowPanel($task->fresh(), $manager));
    }

    public function test_invite_toggle_only_shows_when_the_assignee_changes(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        $replacement = User::factory()->teamMember($team)->create();
        resolve(AssignTaskAction::class)($task, $member, $manager, invite: false);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(EditTask::class, ['record' => $task->getRouteKey()])
            ->assertFormFieldIsHidden('invite', 'form')
            ->fillForm([
                'assignee_id' => $replacement->id,
            ])
            ->assertFormFieldIsVisible('invite', 'form');

        $panel = Livewire::test(TaskAssigneePanel::class, ['record' => $task->fresh()])
            ->mountAction('assign');

        $schema = $panel->instance()->getMountedActionSchemaName();
        $this->assertNotNull($schema);

        $panel
            ->assertFormFieldIsHidden('invite', $schema)
            ->fillForm([
                'assignee_id' => $replacement->id,
            ], $schema)
            ->assertFormFieldIsVisible('invite', $schema);
    }

    public function test_the_assign_modal_shows_person_select_avatars(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        $member->forceFill(['name' => 'Casey Assignee'])->save();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $avatarUrl = Avatars::userUrl($member->fresh(), 64);

        $assertPersonOption = function (mixed $select) use ($member, $avatarUrl): bool {
            if (! $select instanceof PersonSelect) {
                return false;
            }

            $options = $select->getOptions();
            $label = $options[(string) $member->id]
                ?? $options[$member->id]
                ?? null;

            return is_string($label)
                && str_contains($label, 'Casey Assignee')
                && str_contains($label, e($avatarUrl));
        };

        Livewire::test(TaskAssigneePanel::class, ['record' => $task])
            ->mountAction('assign')
            ->assertSchemaComponentExists('assignee_id', checkComponentUsing: $assertPersonOption);

        Livewire::test(EditTask::class, ['record' => $task->getRouteKey()])
            ->assertSchemaComponentExists('assignee_id', checkComponentUsing: $assertPersonOption);
    }

    public function test_manager_can_assign_reassign_update_response_and_clear_from_panel(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        $replacement = User::factory()->teamMember($team)->create();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(TaskAssigneePanel::class, ['record' => $task])
            ->assertActionHasLabel('assign', 'Assign')
            ->callAction('assign', data: [
                'assignee_id' => $member->id,
                'invite' => 0,
            ])
            ->assertNotified();

        $task->refresh();
        $this->assertTrue($task->isAssignedTo($member));
        $this->assertSame(TaskAttendeeStatus::Accepted, $task->attendance?->status);

        Livewire::test(TaskAssigneePanel::class, ['record' => $task])
            ->assertActionHasLabel('assign', 'Reassign')
            ->mountAction('overrideStatus')
            ->assertSchemaComponentExists('status', checkComponentUsing: function (EnumSelect $field): bool {
                $label = $field->getOptionLabel();

                return $label !== null && str_contains($label, '<svg') && str_contains($label, 'Accepted');
            })
            ->fillForm([
                'status' => TaskAttendeeStatus::Tentative->value,
            ])
            ->callMountedAction()
            ->assertNotified();

        $this->assertSame(TaskAttendeeStatus::Tentative, $task->fresh()->attendance?->status);

        Livewire::test(TaskAssigneePanel::class, ['record' => $task->fresh()])
            ->callAction('assign', data: [
                'assignee_id' => $replacement->id,
                'invite' => 0,
            ])
            ->assertNotified();

        $this->assertTrue($task->fresh()->isAssignedTo($replacement));

        Livewire::test(TaskAssigneePanel::class, ['record' => $task->fresh()])
            ->callAction('clear')
            ->assertNotified();

        $this->assertNull($task->fresh()->attendance);
    }

    public function test_the_task_list_shows_the_assignee_with_a_responsive_heading(): void
    {
        ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task] = $this->taskContext();
        $member->forceFill(['name' => 'Casey Assignee'])->save();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        resolve(AssignTaskAction::class)($task, $member, $manager);

        $memberUrl = MemberResource::getUrl('view', ['record' => $member], panel: 'teams', tenant: $team);
        $avatarUrl = (string) $member->fresh()->getFilamentAvatarUrl();
        $statusLabel = TaskAttendeeStatus::NeedsAction->getLabel();

        $list = Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$task->fresh()])
            ->assertSee('Casey Assignee')
            ->assertSee($statusLabel)
            ->assertSee('fi-ta-person', false)
            ->assertSee('fi-ta-person-description', false)
            ->assertSee('md:fi-visible', false)
            ->assertSeeHtml('height: 32px; width: 32px')
            ->assertSeeHtml($memberUrl)
            ->assertSee(str_replace('&', '&amp;', $avatarUrl), false);

        /** @var PersonColumn $column */
        $column = $list->instance()->getTable()->getColumn('attendance.user.name');

        $this->assertSame('md', $column->getHeadingVisibleFrom());
        $this->assertSame($statusLabel, $column->getPersonDescription());
        $this->assertFalse($column->usesResponsiveDescribedAvatarSize());
        $this->assertSame(32, $column->getPersonSize());
    }

    /**
     * @return array{team: Team, manager: User, member: User, task: Task}
     */
    private function taskContext(): array
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create([
            'email' => 'assignee@example.com',
        ]);
        $task = Task::factory()->forTeam($team)->create([
            'summary' => 'Replace pads',
        ]);

        return ['team' => $team, 'manager' => $manager, 'member' => $member, 'task' => $task];
    }

    /**
     * @return TestResponse<Response>
     */
    private function postTaskCalendar(Task $task, User $member, string $method, string $partstat, int $sequence): TestResponse
    {
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'METHOD:'.$method,
            'BEGIN:VTODO',
            'UID:'.$task->uid,
            'SEQUENCE:'.$sequence,
            'DTSTAMP:'.now()->format('Ymd\THis\Z'),
            'ATTENDEE;PARTSTAT='.$partstat.':mailto:'.$member->email,
            'END:VTODO',
            'END:VCALENDAR',
            '',
        ]);

        $to = InboundMailAddress::forTask($task);

        return $this->postMailWebhook([
            'subject' => 'Task reply',
            'date' => now()->toIso8601String(),
            'from' => [
                'text' => $member->email,
                'value' => [['address' => $member->email, 'name' => $member->name]],
            ],
            'to' => [
                'text' => $to,
                'value' => [['address' => $to, 'name' => null]],
            ],
            'attachments' => [[
                'contentType' => 'text/calendar',
                'content' => $ics,
            ]],
            'html' => '<p>reply</p>',
        ]);
    }
}
