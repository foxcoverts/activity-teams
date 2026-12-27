<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AssignTaskAction;
use App\Enums\MembershipRole;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Mail\TaskIcsRefreshMail;
use App\Models\Booking;
use App\Models\Comment;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\BookingLogbookNudgeNotification;
use App\Notifications\TaskInvitationNotification;
use App\Support\Avatars;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\StickyFullSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class MobileTasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('mobile.tasks'))->assertRedirect();
        $this->get(route('mobile.data.tasks'))->assertRedirect();
    }

    public function test_list_shows_only_the_viewers_active_assignments(): void
    {
        [$manager, $member, $teammate, $team] = $this->party();
        $invite = $this->assigned($team, $manager, $member, TaskAttendeeStatus::NeedsAction, 'Check ropes', now()->addDay());
        $overdueInvite = $this->assigned($team, $manager, $member, TaskAttendeeStatus::NeedsAction, 'Overdue restock', now()->subHours(2));
        $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Overdue pads', now()->subDay());
        $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Pack helmets', now()->addDay());
        $this->assigned($team, $manager, $teammate, TaskAttendeeStatus::Accepted, 'Their task');
        Task::factory()->forTeam($team)->completed()->create(['summary' => 'Done already']);
        $declined = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Declined, 'Declined job');

        $this->actingAs($member)
            ->get(route('mobile.tasks'))
            ->assertOk()
            ->assertSeeInOrder([__('Overdue'), 'Overdue pads', 'Overdue restock', __('Needs your response'), 'Check ropes', __('Assigned'), 'Pack helmets'])
            ->assertSeeHtml('href="'.route('mobile.task', $invite).'"')
            ->assertSeeHtml(__('Awaiting response'))
            ->assertSeeHtml(__('Mark complete'))
            ->assertDontSee('Their task')
            ->assertDontSee('Done already')
            ->assertDontSee('Declined job');

        $this->getJson(route('mobile.data.tasks'))
            ->assertOk()
            ->assertJsonPath('invites.0.summary', 'Check ropes')
            ->assertJsonPath('overdue.0.summary', 'Overdue pads')
            ->assertJsonPath('overdue.1.summary', 'Overdue restock')
            ->assertJsonPath('overdue.1.id', (string) $overdueInvite->id)
            ->assertJsonPath('assigned.0.summary', 'Pack helmets')
            ->assertJsonPath('invites.0.url', route('mobile.task', $invite))
            ->assertJsonMissing(['summary' => $declined->summary]);
    }

    public function test_list_shows_priority_and_in_process_status(): void
    {
        [$manager, $member, , $team] = $this->party();
        $high = Task::factory()->forTeam($team)->highPriority()->create([
            'summary' => 'High kit',
            'due_at' => now()->addDay(),
        ]);
        resolve(AssignTaskAction::class)($high, $member, $manager, invite: false);
        $started = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Wash holds', now()->addDays(2));
        $started->markStarted();

        $this->actingAs($member)
            ->get(route('mobile.tasks'))
            ->assertOk()
            ->assertSee('High kit')
            ->assertSee(__('High'))
            ->assertSeeHtml('m4.5 15.75 7.5-7.5 7.5 7.5')
            ->assertSee('Wash holds')
            ->assertSee(__('In process'))
            ->assertSeeHtml('M16.023 9.348h4.992v-.001');

        $this->getJson(route('mobile.data.tasks'))
            ->assertOk()
            ->assertJsonFragment([
                'summary' => 'High kit',
                'priority' => TaskPriority::High->value,
                'priority_label' => __('High'),
                'priority_icon' => 'o-chevron-up',
            ])
            ->assertJsonFragment([
                'summary' => 'Wash holds',
                'status' => TaskStatus::InProcess->value,
                'status_label' => __('In process'),
                'show_status' => true,
                'response_label' => __('In process'),
            ]);
    }

    public function test_all_scope_shows_in_process_on_an_unassigned_task(): void
    {
        [, $member, , $team] = $this->party();
        Task::factory()->forTeam($team)->inProcess()->create([
            'summary' => 'Strip and wash',
            'due_at' => now()->addDay(),
        ]);

        $this->actingAs($member)
            ->get(route('mobile.tasks', ['scope' => 'all']))
            ->assertOk()
            ->assertSee('Strip and wash')
            ->assertSee(__('In process'))
            ->assertSee(__('Medium'))
            ->assertSeeHtml('M16.023 9.348h4.992v-.001')
            ->assertSeeHtml('M5 12h14');

        $this->getJson(route('mobile.data.tasks', ['scope' => 'all']))
            ->assertOk()
            ->assertJsonFragment([
                'summary' => 'Strip and wash',
                'status' => TaskStatus::InProcess->value,
                'show_status' => true,
                'assignee_label' => __('Unassigned'),
            ]);
    }

    public function test_all_scope_lists_in_scope_open_tasks_including_unassigned_and_declined(): void
    {
        [$manager, $member, $teammate, $team] = $this->party();
        $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Pack helmets', now()->addDay());
        $this->assigned($team, $manager, $teammate, TaskAttendeeStatus::Accepted, 'Their task', now()->addDays(2));
        Task::factory()->forTeam($team)->create(['summary' => 'Nobody', 'due_at' => now()->addDays(3)]);
        $this->assigned($team, $manager, $member, TaskAttendeeStatus::Declined, 'Declined job', now()->addDays(4));
        Task::factory()->forTeam($team)->completed()->create(['summary' => 'Done already']);

        $this->actingAs($member)
            ->get(route('mobile.tasks', ['scope' => 'all']))
            ->assertOk()
            ->assertSee('Pack helmets')
            ->assertSee('Their task')
            ->assertSee('Nobody')
            ->assertSee('Declined job')
            ->assertSee(__('Unassigned'))
            ->assertSee(__('Open'))
            ->assertDontSee('Done already')
            ->assertSeeHtml('data-mobile-sheet="task-filters"')
            ->assertSeeHtml('alt="'.__('Assigned to :name', ['name' => $teammate->name]).'"');

        $this->getJson(route('mobile.data.tasks', ['scope' => 'all']))
            ->assertOk()
            ->assertJsonPath('scope', 'all')
            ->assertJsonPath('open.0.summary', 'Pack helmets')
            ->assertJsonFragment(['summary' => 'Their task', 'assignee_label' => $teammate->name])
            ->assertJsonFragment(['summary' => 'Their task', 'can_complete' => false])
            ->assertJsonFragment(['summary' => 'Nobody', 'assignee_label' => __('Unassigned')]);
    }

    public function test_one_team_member_has_no_team_section_in_the_filter_sheet(): void
    {
        [, $member] = $this->party();

        $this->actingAs($member)
            ->get(route('mobile.tasks'))
            ->assertOk()
            ->assertSeeHtml('data-mobile-filter-button')
            ->assertSeeHtml('data-mobile-sheet="task-filters"')
            ->assertDontSeeHtml('data-mobile-sheet="task-teams"')
            ->assertDontSee(__('All teams'));
    }

    public function test_two_team_member_gets_a_vertical_team_group_and_can_filter(): void
    {
        [$manager, $member, , $team] = $this->party();
        $second = Team::factory()->withTasks()->create(['name' => 'Kayaking']);
        $second->grant($member, MembershipRole::Member);
        $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Climbing kit', now()->addDay());
        $secondManager = User::factory()->teamManager($second)->create();
        $this->assigned($second, $secondManager, $member, TaskAttendeeStatus::Accepted, 'Kayak check', now()->addDays(2));

        $this->actingAs($member)
            ->get(route('mobile.tasks'))
            ->assertOk()
            ->assertSee(__('All teams'))
            ->assertSee($team->name)
            ->assertSee('Kayaking')
            ->assertSee('Climbing kit')
            ->assertSee('Kayak check')
            ->assertDontSeeHtml('data-mobile-sheet="task-teams"');

        $this->get(route('mobile.tasks', ['team' => $team->id]))
            ->assertOk()
            ->assertSee('Climbing kit')
            ->assertDontSee('Kayak check');
    }

    public function test_four_team_member_gets_a_searchable_team_picker(): void
    {
        [, $member, , $team] = $this->party();

        foreach (['Kayaking', 'Caving', 'Cycling'] as $name) {
            Team::factory()->withTasks()->create(['name' => $name])->grant($member, MembershipRole::Member);
        }

        $this->actingAs($member)
            ->get(route('mobile.tasks'))
            ->assertOk()
            ->assertSeeHtml('data-mobile-sheet-open="task-teams"')
            ->assertSeeHtml('data-mobile-sheet="task-teams"')
            ->assertSeeHtml('data-mobile-picker-search')
            ->assertSee($team->name)
            ->assertSee('Cycling');
    }

    public function test_an_out_of_scope_team_is_an_empty_list_that_keeps_the_filters(): void
    {
        [$manager, $member, , $team] = $this->party();
        $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Pack helmets', now()->addDay());
        $other = Team::factory()->withTasks()->create();

        $this->actingAs($member)
            ->get(route('mobile.tasks', ['team' => $other->id]))
            ->assertOk()
            ->assertDontSee('Pack helmets')
            ->assertSee(__('No tasks assigned to you right now.'))
            ->assertSeeHtml('data-mobile-filter-button')
            ->assertSeeHtml('data-mobile-sheet="task-filters"')
            ->assertSee(__('Assigned'))
            ->assertSee(__('All'));

        $this->getJson(route('mobile.data.tasks', ['team' => $other->id, 'scope' => 'all']))
            ->assertOk()
            ->assertJsonPath('open', [])
            ->assertJsonPath('overdue', [])
            ->assertJsonPath('invites', []);
    }

    public function test_more_and_home_open_tasks_in_the_app(): void
    {
        [$manager, $member, , $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Overdue pad check', now()->subDay());

        $this->actingAs($member)
            ->get(route('mobile.more'))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.tasks').'"')
            ->assertDontSeeHtml(TaskResource::getUrl(panel: 'member'));

        $this->get(route('mobile.home'))
            ->assertOk()
            ->assertSee('Overdue pad check')
            ->assertSeeHtml('href="'.route('mobile.task', $task).'"')
            ->assertDontSeeHtml(MobileUrl::fullSite(TaskResource::viewUrl($task)));
    }

    public function test_more_hides_tasks_when_the_member_cannot_view_any(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member)
            ->get(route('mobile.more'))
            ->assertOk()
            ->assertDontSeeHtml(route('mobile.tasks'));

        $this->get(route('mobile.tasks'))->assertForbidden();
    }

    public function test_a_teammate_can_open_someone_elses_task_and_outsiders_cannot(): void
    {
        [$manager, $member, $teammate, $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Their pads');
        $outsider = User::factory()->teamMember(Team::factory()->withTasks()->create())->create();
        $suspended = User::factory()->teamMember($team)->suspended()->create();

        $this->actingAs($teammate)
            ->get(route('mobile.task', $task))
            ->assertOk()
            ->assertSee('Their pads')
            ->assertDontSeeHtml(__('Accept'))
            ->assertDontSeeHtml(__('Mark complete'));

        $this->getJson(route('mobile.data.task', $task))
            ->assertOk()
            ->assertJsonPath('task.id', (string) $task->getKey())
            ->assertJsonPath('task.url', route('mobile.task', $task))
            ->assertJsonPath('task.data_url', route('mobile.data.task', $task))
            ->assertJsonPath('task.can_warm', true)
            ->assertJsonPath('task.can_respond', false);

        $this->actingAs($outsider)
            ->get(route('mobile.task', $task))
            ->assertForbidden();

        $this->actingAs($suspended)
            ->get(route('mobile.task', $task))
            ->assertForbidden();
    }

    public function test_back_from_an_assigned_task_opens_the_assigned_list(): void
    {
        [$manager, $member, , $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Pack helmets');

        $this->actingAs($member)
            ->get(route('mobile.task', $task))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.tasks').'"')
            ->assertDontSeeHtml('href="'.route('mobile.tasks', ['scope' => 'all']).'"');
    }

    public function test_back_from_a_task_missing_from_assigned_opens_the_all_list(): void
    {
        [$manager, $member, $teammate, $team] = $this->party();
        $theirs = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Their pads');
        $declined = $this->assigned($team, $manager, $teammate, TaskAttendeeStatus::Declined, 'Declined job');

        $this->actingAs($teammate)
            ->get(route('mobile.task', $theirs))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.tasks', ['scope' => 'all']).'"');

        $this->get(route('mobile.task', $declined))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.tasks', ['scope' => 'all']).'"');
    }

    public function test_back_from_a_completed_task_keeps_the_assigned_list(): void
    {
        [$manager, $member, , $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Done already');
        $task->markCompleted();

        $this->actingAs($member)
            ->get(route('mobile.task', $task))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.tasks').'"')
            ->assertDontSeeHtml('href="'.route('mobile.tasks', ['scope' => 'all']).'"');
    }

    public function test_detail_payload_matches_the_screen_and_marks_the_notice_read(): void
    {
        [$manager, $member, , $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::NeedsAction, 'Wall inspection');
        $task->forceFill(['description' => 'Bring the **torque wrench**.'])->save();
        Comment::factory()->forTask($task)->create([
            'author_id' => $manager->id,
            'body' => 'Pads first.',
        ]);
        $member->notify(new TaskInvitationNotification($task->fresh(['team'])));

        $this->actingAs($member)
            ->get(route('mobile.task', $task))
            ->assertOk()
            ->assertSee('Wall inspection')
            ->assertSee($member->name)
            ->assertSeeHtml(str_replace('&', '&amp;', Avatars::userUrl($member, 64)))
            ->assertSeeHtml('<strong>torque wrench</strong>')
            ->assertSeeHtml(__('Accept'))
            ->assertSeeHtml(__('Maybe'))
            ->assertSeeHtml(__('Decline'))
            ->assertSeeHtml('M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809')
            ->assertSeeHtml('M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0ZM8.94 6.94')
            ->assertSeeHtml('M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM8.28 7.22')
            ->assertSeeHtml('data-mobile-share')
            ->assertSeeHtml('data-mobile-comments')
            ->assertSee(__('Not started'))
            ->assertSee(__('Medium'))
            ->assertSee(__('Awaiting response'))
            ->assertSeeHtml('M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z')
            ->assertSeeHtml('M5 12h14')
            ->assertSee('Pads first.')
            ->assertSeeHtml(__('Open on full site'))
            ->assertSeeHtml(MobileUrl::fullSite(TaskResource::viewUrl($task)));

        $this->assertSame(0, $member->unreadNotifications()->count());

        $data = $this->getJson(route('mobile.data.task', $task))->assertOk();
        $this->assertSame('Wall inspection', $data->json('task.summary'));
        $this->assertSame($member->name, $data->json('task.assignee_name'));
        $this->assertSame(Avatars::userUrl($member, 64), $data->json('task.assignee_avatar_url'));
        $this->assertSame(route('mobile.data.task', $task), $data->json('task.data_url'));
        $this->assertSame(TaskResource::viewUrl($task), $data->json('task.share.url'));
        $this->assertSame(route('task.show.ics', $task), $data->json('task.share.calendar_url'));
        $this->assertSame('Pads first.', $data->json('task.comments.items.0.body'));
        $this->assertTrue($data->json('task.can_respond'));
        $this->assertTrue($data->json('task.can_start'));
        $this->assertNotNull($data->json('task.notes_html'));
        $this->assertArrayHasKey('directions', $data->json('task'));
    }

    public function test_assignee_can_accept_complete_and_reopen(): void
    {
        [$manager, $member, , $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::NeedsAction, 'Fit pads');

        $this->actingAs($member);

        $this->post(route('mobile.task.respond', $task), [
            'response' => TaskAttendeeStatus::Accepted->value,
        ])
            ->assertRedirect(route('mobile.task', $task))
            ->assertSessionHas('status', __('Response updated'));

        $this->assertSame(TaskAttendeeStatus::Accepted, $task->fresh()->attendance?->status);

        $this->get(route('mobile.task', $task))
            ->assertOk()
            ->assertSee(__('Change your response'))
            ->assertSeeHtml(__('Maybe'))
            ->assertSeeHtml(__('Decline'))
            ->assertSeeHtml('text-amber-500')
            ->assertSeeHtml('text-rose-600')
            ->assertSeeHtml('M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0ZM8.94 6.94')
            ->assertSeeHtml('M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM8.28 7.22');

        $this->post(route('mobile.task.start', $task))
            ->assertRedirect(route('mobile.task', $task))
            ->assertSessionHas('status', __('Task started.'));

        $this->assertSame(TaskStatus::InProcess, $task->fresh()->status);

        $this->from(route('mobile.tasks'))
            ->post(route('mobile.task.complete', $task))
            ->assertRedirect(route('mobile.tasks'))
            ->assertSessionHas('status', __('Marked complete.'));

        $this->assertTrue($task->fresh()->isComplete());

        $this->from(route('mobile.task', $task))
            ->post(route('mobile.task.complete', $task))
            ->assertRedirect(route('mobile.task', $task))
            ->assertSessionHas('status', __('Marked incomplete.'));

        $this->assertFalse($task->fresh()->isComplete());
    }

    public function test_writes_are_refused_without_permission(): void
    {
        [$manager, $member, $teammate, $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::NeedsAction, 'Fit pads');

        $this->actingAs($teammate);

        $this->post(route('mobile.task.respond', $task), [
            'response' => TaskAttendeeStatus::Accepted->value,
        ])->assertForbidden();

        $this->post(route('mobile.task.complete', $task))->assertForbidden();
        $this->post(route('mobile.task.start', $task))->assertForbidden();

        $this->assertSame(TaskAttendeeStatus::NeedsAction, $task->fresh()->attendance?->status);
        $this->assertSame(TaskStatus::NeedsAction, $task->fresh()->status);
    }

    public function test_a_comment_can_be_posted_and_a_comment_query_opens_that_row(): void
    {
        [$manager, $member, , $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Fit pads');
        $comment = Comment::factory()->forTask($task)->create([
            'author_id' => $manager->id,
            'body' => 'Bring the drill.',
        ]);

        $this->actingAs($member)
            ->get(route('mobile.task', $task).'?comment='.$comment->id)
            ->assertOk()
            ->assertSeeHtml('data-mobile-comments open')
            ->assertSee('Bring the drill.');

        $response = $this->post(route('mobile.task.comments.store', $task), [
            'body' => 'On it.',
        ]);

        $posted = Comment::query()
            ->where('commentable_id', $task->id)
            ->where('author_id', $member->id)
            ->where('body', 'On it.')
            ->firstOrFail();

        $response
            ->assertRedirect(route('mobile.task', $task).'#comment-'.$posted->id)
            ->assertSessionHas('status', __('Comment posted.'));
    }

    public function test_assignee_can_email_the_calendar_invite(): void
    {
        Mail::fake();
        [$manager, $member, $teammate, $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::Accepted, 'Fit pads');

        $this->actingAs($member)
            ->post(route('mobile.task.email-invite', $task))
            ->assertRedirect(route('mobile.task', $task))
            ->assertSessionHas('status', __('Task details have been sent to your email address.'));

        Mail::assertQueued(TaskIcsRefreshMail::class, fn (TaskIcsRefreshMail $mail): bool => $mail->hasTo($member->email));

        Mail::fake();

        $this->actingAs($teammate)
            ->post(route('mobile.task.email-invite', $task))
            ->assertForbidden();

        Mail::assertNothingQueued();
    }

    public function test_inbox_and_filament_urls_open_the_mobile_task(): void
    {
        [$manager, $member, , $team] = $this->party();
        $task = $this->assigned($team, $manager, $member, TaskAttendeeStatus::NeedsAction, 'Fit pads');
        $member->notify(new TaskInvitationNotification($task->fresh(['team'])));
        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member)
            ->get(route('mobile.inbox.show', $row))
            ->assertRedirect('/m/tasks/'.$task->getKey());

        $this->assertFalse(StickyFullSite::enabled());
        $this->assertSame('/m/tasks/'.$task->getKey(), MobileUrl::toMobile(TaskResource::viewUrl($task)));
        $this->assertSame(TaskResource::viewUrl($task), MobileUrl::toFilament(route('mobile.task', $task)));
        $this->assertSame('/m/tasks', MobileUrl::toMobile(TaskResource::getUrl(panel: 'member')));
        $this->assertSame(
            '/m/tasks/'.$task->getKey().'?comment=01commentulid000000000000',
            MobileUrl::toMobile(TaskResource::viewUrl($task).'?comment=01commentulid000000000000'),
        );
        $this->assertNull(MobileUrl::toMobile('/teams/'.$team->slug.'/tasks'));
        $this->assertNull(MobileUrl::toMobile('/teams/'.$team->slug.'/tasks/create'));
        $this->assertNull(MobileUrl::toMobile('/teams/'.$team->slug.'/tasks/'.$task->getKey().'/edit'));
    }

    public function test_opening_an_unmapped_notice_still_exits_to_the_full_site(): void
    {
        [$manager, $member, , $team] = $this->party();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingLogbookNudgeNotification($booking));
        $row = $member->notifications()->firstOrFail();
        $destination = $row->destinationUrl();
        $this->assertNotNull($destination);
        $this->assertStringNotContainsString('/m/', $destination);

        $this->actingAs($member)
            ->get(route('mobile.inbox.show', $row))
            ->assertRedirect($destination);

        $this->assertTrue(StickyFullSite::enabled());
    }

    /**
     * @return array{0: User, 1: User, 2: User, 3: Team}
     */
    private function party(): array
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $teammate = User::factory()->teamMember($team)->create();

        return [$manager, $member, $teammate, $team];
    }

    private function assigned(
        Team $team,
        User $manager,
        User $assignee,
        TaskAttendeeStatus $status,
        string $summary,
        mixed $dueAt = null,
    ): Task {
        $task = Task::factory()->forTeam($team)->create([
            'summary' => $summary,
            'due_at' => $dueAt,
        ]);
        resolve(AssignTaskAction::class)($task, $assignee, $manager, invite: $status === TaskAttendeeStatus::NeedsAction);

        if ($status !== TaskAttendeeStatus::NeedsAction && $status !== TaskAttendeeStatus::Accepted) {
            TaskAttendance::query()->where('task_id', $task->id)->update(['status' => $status]);
        }

        return $task->fresh(['attendance', 'team', 'venue']) ?? $task;
    }
}
