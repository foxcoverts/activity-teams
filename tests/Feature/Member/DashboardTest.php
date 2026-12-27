<?php

declare(strict_types=1);

namespace Tests\Feature\Member;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskPriority;
use App\Enums\TeamFeature;
use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Filament\Member\Widgets\AllCaughtUpWidget;
use App\Filament\Member\Widgets\AssignedTasksWidget;
use App\Filament\Member\Widgets\DebriefsDueWidget;
use App\Filament\Member\Widgets\LatestNewsWidget;
use App\Filament\Member\Widgets\MyTeamsWidget;
use App\Filament\Member\Widgets\NeedsResponseWidget;
use App\Filament\Member\Widgets\NextLedBookingWidget;
use App\Filament\Member\Widgets\OverdueTasksWidget;
use App\Filament\Member\Widgets\ThisWeekWidget;
use App\Filament\Teams\Resources\NewsPosts\Pages\ViewNewsPost;
use App\Livewire\NotificationCentre;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\LeadNeededNotification;
use App\Notifications\NewsPublishedNotification;
use App\Support\MemberDashboard;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

final class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-03 12:00:00');
        Filament::setCurrentPanel('member');

        $this->member = User::factory()->teamMember()->create();
        $this->actingAs($this->member);
    }

    /**
     * @param  array<string, string|null>  $attributes
     */
    private function booking(string $start, ?BookingAttendeeStatus $status, array $attributes = []): Booking
    {
        $booking = Booking::factory()
            ->forTeam($this->member->teams()->firstOrFail())
            ->confirmed()
            ->create([
                'start_at' => $start,
                'end_at' => Date::parse($start)->addHours(2),
                'group_name' => null,
                ...$attributes,
            ]);

        if ($status instanceof BookingAttendeeStatus) {
            $booking->attendees()->attach($this->member->id, ['status' => $status->value]);
        }

        return $booking;
    }

    public function test_the_dashboard_page_shows_the_sections_in_the_fixed_order(): void
    {
        $this->assertSame([
            DebriefsDueWidget::class,
            ThisWeekWidget::class,
            OverdueTasksWidget::class,
            NeedsResponseWidget::class,
            AssignedTasksWidget::class,
            NextLedBookingWidget::class,
            AllCaughtUpWidget::class,
            MyTeamsWidget::class,
            LatestNewsWidget::class,
        ], Livewire::test(Dashboard::class)->instance()->getWidgets());

        $this->get(Dashboard::getUrl(panel: 'member'))->assertOk();
    }

    public function test_booking_widgets_prefer_group_over_audience_in_the_title_suffix(): void
    {
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()->withAudience($audience)->create(['name' => 'Climbing']);

        $this->booking(now()->addDay()->toDateTimeString(), BookingAttendeeStatus::Accepted, [
            'activity_id' => $activity->id,
            'activity_label' => null,
            'audience_id' => $audience->id,
            'group_name' => '1st Anytown Scouts',
        ]);

        Livewire::test(ThisWeekWidget::class)
            ->assertSee('Climbing')
            ->assertSeeHtml('· 1st Anytown Scouts')
            ->assertDontSeeHtml('· Scouts');
    }

    public function test_it_shows_all_caught_up_and_no_other_section_when_nothing_needs_attention(): void
    {
        Livewire::test(AllCaughtUpWidget::class)
            ->assertSee("You're all caught up")
            ->assertSee('Open a team below to get started.')
            ->assertDontSee('Browse team bookings');
        Livewire::test(ThisWeekWidget::class)->assertDontSee('This week');
        $this->assertTrue(Livewire::test(OverdueTasksWidget::class)->viewData('overdue')->isEmpty());
        Livewire::test(NeedsResponseWidget::class)->assertDontSee('Needs your response');
        Livewire::test(AssignedTasksWidget::class)->assertDontSee('Your tasks');
        Livewire::test(NextLedBookingWidget::class)->assertDontSee('Next booking you lead');
        Livewire::test(LatestNewsWidget::class)->assertDontSee('Latest news');
    }

    public function test_all_caught_up_omits_the_teams_prompt_when_the_member_has_no_teams(): void
    {
        $this->member->teams()->firstOrFail()->recordLeft($this->member);

        Livewire::test(AllCaughtUpWidget::class)
            ->assertSee("You're all caught up")
            ->assertDontSee('Open a team below to get started.')
            ->assertDontSee('Browse team bookings');
    }

    public function test_my_teams_lists_each_current_team_with_role_and_hides_when_none_remain(): void
    {
        $team = $this->member->teams()->firstOrFail();

        Livewire::test(MyTeamsWidget::class)
            ->assertSee('My Teams')
            ->assertSee($team->name)
            ->assertSee(MembershipRole::Member->getLabel());

        $second = Team::factory()->create(['name' => 'Zulu Climbers']);
        $second->grant($this->member, MembershipRole::Member);

        Livewire::test(MyTeamsWidget::class)
            ->assertSee($team->name)
            ->assertSee('Zulu Climbers');

        $team->recordLeft($this->member);
        $second->recordLeft($this->member);

        Livewire::test(MyTeamsWidget::class)->assertDontSee('My Teams');
    }

    public function test_this_week_lists_commitments_but_not_declined_or_cancelled_or_later_bookings(): void
    {
        $accepted = $this->booking('2026-11-05 18:00:00', BookingAttendeeStatus::Accepted);
        $awaiting = $this->booking('2026-11-04 18:00:00', BookingAttendeeStatus::NeedsAction);
        $declined = $this->booking('2026-11-04 10:00:00', BookingAttendeeStatus::Declined);
        $declinedLead = $this->booking('2026-11-04 11:00:00', BookingAttendeeStatus::Declined, ['lead_instructor_id' => $this->member->id]);
        $cancelled = $this->booking('2026-11-04 12:00:00', BookingAttendeeStatus::Accepted);
        $cancelled->update(['status' => 'cancelled']);

        $later = $this->booking('2026-11-20 12:00:00', BookingAttendeeStatus::Accepted);

        $widget = Livewire::test(ThisWeekWidget::class)
            ->assertSee('This week')
            ->assertSee('Can you help with this?');
        $ids = $widget->viewData('rows')->pluck('id')->all();

        $this->assertSame([$awaiting->id, $accepted->id], $ids);
        $this->assertNotContains($declined->id, $ids);
        $this->assertNotContains($declinedLead->id, $ids);
        $this->assertNotContains($cancelled->id, $ids);
        $this->assertNotContains($later->id, $ids);
        Livewire::test(AllCaughtUpWidget::class)->assertDontSee("You're all caught up");
    }

    public function test_led_tentative_bookings_appear_and_are_marked_tentative(): void
    {
        $this->booking('2026-11-05 18:00:00', BookingAttendeeStatus::Accepted, [
            'lead_instructor_id' => $this->member->id,
            'status' => 'tentative',
        ]);

        Livewire::test(ThisWeekWidget::class)
            ->assertSee('Lead instructor')
            ->assertSee('Tentative')
            ->assertDontSeeHtml('fi-badge');
    }

    public function test_needs_response_separates_awaiting_from_maybe_and_limits_maybe_to_three_months(): void
    {
        $awaitingFar = $this->booking('2027-03-01 18:00:00', BookingAttendeeStatus::NeedsAction);
        $maybeSoon = $this->booking('2026-12-01 18:00:00', BookingAttendeeStatus::Tentative);
        $maybeFar = $this->booking('2027-03-01 18:00:00', BookingAttendeeStatus::Tentative);
        $inWindow = $this->booking('2026-11-05 18:00:00', BookingAttendeeStatus::NeedsAction);

        $widget = Livewire::test(NeedsResponseWidget::class)->assertSee('Needs your response');

        $this->assertSame([$awaitingFar->id], $widget->viewData('awaiting')->pluck('id')->all());
        $this->assertSame([$maybeSoon->id], $widget->viewData('maybe')->pluck('id')->all());
        $this->assertNotContains($maybeFar->id, $widget->viewData('maybe')->pluck('id')->all());
        $this->assertContains($inWindow->id, Livewire::test(ThisWeekWidget::class)->viewData('rows')->pluck('id')->all());
    }

    public function test_awaiting_response_shows_five_rows_and_the_total(): void
    {
        foreach (range(1, 7) as $day) {
            $this->booking('2026-12-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).' 18:00:00', BookingAttendeeStatus::NeedsAction);
        }

        $widget = Livewire::test(NeedsResponseWidget::class)->assertSee('Awaiting response');

        $this->assertCount(5, $widget->viewData('awaiting'));
        $this->assertSame(7, $widget->viewData('awaitingTotal'));
    }

    public function test_next_led_day_lists_every_confirmed_booking_that_day_and_hides_when_inside_the_window(): void
    {
        $morning = $this->booking('2026-12-10 09:00:00', BookingAttendeeStatus::Accepted, ['lead_instructor_id' => $this->member->id]);
        $evening = $this->booking('2026-12-10 18:00:00', BookingAttendeeStatus::Accepted, ['lead_instructor_id' => $this->member->id]);
        $otherDay = $this->booking('2026-12-11 18:00:00', BookingAttendeeStatus::Accepted, ['lead_instructor_id' => $this->member->id]);

        $widget = Livewire::test(NextLedBookingWidget::class)->assertSee('Next booking you lead');

        $this->assertEquals([$morning->id, $evening->id], $widget->viewData('rows')->pluck('id')->all());
        $this->assertNotContains($otherDay->id, $widget->viewData('rows')->pluck('id')->all());

        $this->booking('2026-11-05 18:00:00', BookingAttendeeStatus::Accepted, ['lead_instructor_id' => $this->member->id]);

        Livewire::test(NextLedBookingWidget::class)->assertDontSee('Next booking you lead');
    }

    public function test_a_led_booking_that_has_not_been_accepted_shows_the_lead_warning(): void
    {
        $this->booking('2026-12-10 09:00:00', null, ['lead_instructor_id' => $this->member->id]);

        Livewire::test(NextLedBookingWidget::class)
            ->assertSee('Next booking you lead')
            ->assertSee('You are the lead instructor.');
    }

    public function test_a_booking_appears_in_one_section_only(): void
    {
        $booking = $this->booking('2026-12-10 09:00:00', BookingAttendeeStatus::NeedsAction, ['lead_instructor_id' => $this->member->id]);

        $this->assertSame([$booking->id], Livewire::test(NeedsResponseWidget::class)->viewData('awaiting')->pluck('id')->all());
        $this->assertTrue(Livewire::test(NextLedBookingWidget::class)->viewData('rows')->isEmpty());
    }

    public function test_responding_from_the_dashboard_updates_the_section_and_notifies_the_others(): void
    {
        $booking = $this->booking('2026-11-05 18:00:00', BookingAttendeeStatus::NeedsAction);

        Livewire::test(ThisWeekWidget::class)
            ->assertSee(__('Respond'))
            ->callAction('respondNo', arguments: ['booking' => (string) $booking->id])
            ->assertHasNoErrors()
            ->assertDispatched('booking-attendance-updated')
            ->assertDontSee('This week');

        $this->assertSame(
            BookingAttendeeStatus::Declined,
            $booking->fresh()->attendees()->findOrFail($this->member->id)->attendance->status,
        );
        Livewire::test(AllCaughtUpWidget::class)->assertSee("You're all caught up");
    }

    public function test_unread_inbox_notices_block_all_caught_up_without_a_dashboard_section(): void
    {
        $booking = $this->booking('2026-12-10 09:00:00', null);
        $this->member->notify(new LeadNeededNotification($booking, null));

        Livewire::test(AllCaughtUpWidget::class)->assertDontSee("You're all caught up");
        $this->get(Dashboard::getUrl(panel: 'member'))
            ->assertOk()
            ->assertDontSee('Mark shown read');
    }

    public function test_mark_read_cannot_touch_another_members_notifications(): void
    {
        $other = User::factory()->teamMember()->create();
        $booking = $this->booking('2026-12-10 09:00:00', null);
        $other->notify(new LeadNeededNotification($booking, null));

        Livewire::test(NotificationCentre::class)->call('markRead', $other->notifications()->first()->id);

        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_latest_news_shows_the_newest_recent_post_with_a_new_marker_and_reading_it_clears_the_notice(): void
    {
        $team = $this->member->teams()->firstOrFail();
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Stale announcement',
            'published_at' => now()->subDays(31),
        ]);

        Livewire::test(LatestNewsWidget::class)->assertDontSee('Latest news');

        $post = NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Camp is on',
            'published_at' => now()->subDays(2),
        ]);
        NewsPost::factory()->forTeam(Team::factory()->create())->published()->create(['title' => 'Other team news', 'published_at' => now()->subHour()]);

        $widget = Livewire::test(LatestNewsWidget::class)
            ->assertSee('Latest news')
            ->assertSee('Camp is on')
            ->assertDontSee('Other team news');
        $this->assertFalse($widget->viewData('isNew'));

        $this->member->notify(new NewsPublishedNotification($post));

        $this->assertTrue(Livewire::test(LatestNewsWidget::class)->viewData('isNew'));

        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);
        Livewire::test(ViewNewsPost::class, ['record' => $post->slug]);

        $this->assertSame(0, $this->member->unreadNotifications()->count());
        $this->assertSame(1, $this->member->notifications()->whereNotNull('digest_notified_at')->count());
    }

    public function test_news_does_not_hide_the_all_caught_up_message(): void
    {
        NewsPost::factory()->forTeam($this->member->teams()->firstOrFail())->published()->create(['published_at' => now()->subDay()]);

        Livewire::test(AllCaughtUpWidget::class)->assertSee("You're all caught up");
        Livewire::test(LatestNewsWidget::class)->assertSee('Latest news');
    }

    public function test_a_failing_section_is_reported_and_never_shown_as_all_caught_up(): void
    {
        $this->app->bind(MemberDashboard::class, fn ($app, array $parameters): MemberDashboard => new class($parameters['user']) extends MemberDashboard
        {
            public function thisWeek(): array
            {
                throw new RuntimeException('boom');
            }
        });

        Livewire::test(ThisWeekWidget::class)->assertSee('Something went wrong loading part of your dashboard');
        Livewire::test(AllCaughtUpWidget::class)->assertDontSee("You're all caught up");
    }

    public function test_marking_notices_read_refreshes_the_sidebar_and_topbar_badges(): void
    {
        $booking = $this->booking('2026-12-10 09:00:00', null);
        $this->member->notify(new LeadNeededNotification($booking, null));

        Livewire::test(NotificationCentre::class)
            ->call('markAllRead')
            ->assertDispatched('refresh-sidebar')
            ->assertDispatched('refresh-topbar');
    }

    public function test_bookings_that_have_ended_are_dimmed_in_this_week(): void
    {
        $this->booking('2026-11-03 08:00:00', BookingAttendeeStatus::Accepted);

        Livewire::test(ThisWeekWidget::class)->assertSeeHtml('opacity-60');

        Livewire::test(ThisWeekWidget::class)->call('$refresh');
        $this->travelTo(Date::parse('2026-11-03 07:00:00'));

        Livewire::test(ThisWeekWidget::class)->assertDontSeeHtml('opacity-60');
    }

    public function test_debriefs_due_takes_ended_led_sessions_out_of_this_week_and_stays_vivid(): void
    {
        $team = $this->member->teams()->firstOrFail();
        $team->enableFeature(TeamFeature::Debrief, now()->subMonths(2));
        $team->save();

        $booking = $this->booking('2026-11-03 08:00:00', BookingAttendeeStatus::Accepted, [
            'lead_instructor_id' => $this->member->id,
            'activity_label' => 'Debrief session',
        ]);

        Livewire::test(ThisWeekWidget::class)
            ->assertDontSee('Debrief session')
            ->assertDontSeeHtml('opacity-60');

        Livewire::test(DebriefsDueWidget::class)
            ->assertSee('Debriefs due')
            ->assertSee('Debrief session')
            ->assertDontSeeHtml('opacity-60');

        $this->assertTrue($booking->fresh()->needsDebrief());
    }

    public function test_overdue_lists_past_due_work_including_unanswered_invites(): void
    {
        $team = $this->enableTasks();
        $overdue = $this->assignedTask($team, TaskAttendeeStatus::Accepted, [
            'summary' => 'Overdue pad check',
            'due_at' => now()->subDay(),
            'priority' => TaskPriority::Low,
        ]);
        $overdueInvite = $this->assignedTask($team, TaskAttendeeStatus::NeedsAction, [
            'summary' => 'Late restock request',
            'due_at' => now()->subHours(2),
            'priority' => TaskPriority::High,
        ]);
        $this->assignedTask($team, TaskAttendeeStatus::NeedsAction, [
            'summary' => 'Invite to restock',
            'due_at' => now()->addDays(3),
            'priority' => TaskPriority::High,
        ]);
        $this->assignedTask($team, TaskAttendeeStatus::Accepted, [
            'summary' => 'Later low priority',
            'due_at' => now()->addDays(5),
            'priority' => TaskPriority::Low,
        ]);
        $this->assignedTask($team, TaskAttendeeStatus::Declined, [
            'summary' => 'Declined task',
            'due_at' => now()->subDay(),
        ]);

        $widget = Livewire::test(OverdueTasksWidget::class)
            ->assertSee('Overdue')
            ->assertSee('Overdue pad check')
            ->assertSee('Late restock request')
            ->assertSee('Can you take this on?')
            ->assertSeeHtml('bg-red-50')
            ->assertDontSee('Invite to restock')
            ->assertDontSee('Later low priority')
            ->assertDontSee('Declined task');

        $this->assertSame(
            [$overdue->id, $overdueInvite->id],
            $widget->viewData('overdue')->pluck('id')->all(),
        );
        $this->assertSame(TaskResource::getUrl('index'), $widget->viewData('tasksUrl'));
        Livewire::test(AllCaughtUpWidget::class)->assertDontSee("You're all caught up");
        Livewire::test(AssignedTasksWidget::class)
            ->assertSee('Later low priority')
            ->assertDontSee('Overdue pad check')
            ->assertDontSee('Late restock request');
        Livewire::test(NeedsResponseWidget::class)
            ->assertSee('Invite to restock')
            ->assertDontSee('Late restock request');
    }

    public function test_needs_response_lists_task_invites_with_respond_actions(): void
    {
        $team = $this->enableTasks();
        $invite = $this->assignedTask($team, TaskAttendeeStatus::NeedsAction, [
            'summary' => 'Invite to restock',
            'due_at' => now()->addDays(3),
            'priority' => TaskPriority::High,
        ]);
        $this->assignedTask($team, TaskAttendeeStatus::Accepted, [
            'summary' => 'Already accepted',
            'due_at' => now()->addWeek(),
        ]);

        $widget = Livewire::test(NeedsResponseWidget::class)
            ->assertSee('Needs your response')
            ->assertSee('Tasks')
            ->assertSee('Invite to restock')
            ->assertSee('Can you take this on?')
            ->assertSee(__('Respond'))
            ->assertDontSee('Already accepted');

        $this->assertSame([$invite->id], $widget->viewData('tasks')->pluck('id')->all());
        $this->assertSame(1, $widget->viewData('tasksTotal'));
        Livewire::test(AssignedTasksWidget::class)->assertDontSee('Invite to restock');
        Livewire::test(OverdueTasksWidget::class)->assertDontSee('Invite to restock');
    }

    public function test_accepting_a_task_invite_from_the_dashboard_moves_it_to_your_tasks(): void
    {
        $invite = $this->assignedTask($this->enableTasks(), TaskAttendeeStatus::NeedsAction, [
            'summary' => 'Please accept me',
            'due_at' => now()->addDays(2),
        ]);

        Livewire::test(NeedsResponseWidget::class)
            ->assertSee('Please accept me')
            ->callAction('respondTaskAccepted', arguments: ['task' => (string) $invite->id])
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-updated')
            ->assertDontSee('Please accept me');

        $this->assertSame(TaskAttendeeStatus::Accepted, $invite->fresh()->attendance?->status);

        Livewire::test(AssignedTasksWidget::class)
            ->assertSee('Your tasks')
            ->assertSee('Please accept me');
    }

    public function test_declining_a_task_invite_from_the_dashboard_removes_it(): void
    {
        $invite = $this->assignedTask($this->enableTasks(), TaskAttendeeStatus::NeedsAction, [
            'summary' => 'Please decline me',
            'due_at' => now()->addDays(2),
        ]);

        Livewire::test(NeedsResponseWidget::class)
            ->assertSee('Please decline me')
            ->callAction('respondTaskDeclined', arguments: ['task' => (string) $invite->id])
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-updated')
            ->assertDontSee('Needs your response');

        $this->assertSame(TaskAttendeeStatus::Declined, $invite->fresh()->attendance?->status);
        Livewire::test(AssignedTasksWidget::class)->assertDontSee('Please decline me');
        Livewire::test(AllCaughtUpWidget::class)->assertSee("You're all caught up");
    }

    public function test_your_tasks_shows_one_row_by_default_and_all_tasks_when_truncated(): void
    {
        $team = $this->enableTasks();

        foreach (range(1, 5) as $day) {
            $this->assignedTask($team, TaskAttendeeStatus::Accepted, [
                'summary' => "Assigned {$day}",
                'due_at' => now()->addDays($day),
                'priority' => TaskPriority::Medium,
            ]);
        }

        $widget = Livewire::test(AssignedTasksWidget::class)
            ->assertSee('Your tasks')
            ->assertSee('Show more')
            ->assertSee('All tasks');

        $this->assertCount(4, $widget->viewData('assigned'));
        $this->assertSame(5, $widget->viewData('assignedTotal'));
        $widget->assertSeeHtml('x-show="!expanded"');
    }

    public function test_your_tasks_alone_prevents_all_caught_up(): void
    {
        $this->assignedTask($this->enableTasks(), TaskAttendeeStatus::Accepted, [
            'summary' => 'Only open task',
            'due_at' => now()->addWeek(),
        ]);

        Livewire::test(AssignedTasksWidget::class)->assertSee('Your tasks');
        Livewire::test(AllCaughtUpWidget::class)->assertDontSee("You're all caught up");
    }

    public function test_your_tasks_see_all_count_includes_remaining_assigned(): void
    {
        $team = $this->enableTasks();

        foreach (range(1, 5) as $day) {
            $this->assignedTask($team, TaskAttendeeStatus::Accepted, [
                'summary' => "Assigned {$day}",
                'due_at' => now()->addDays($day),
                'priority' => TaskPriority::Medium,
            ]);
        }

        $widget = Livewire::test(AssignedTasksWidget::class)
            ->assertSee('All tasks')
            ->assertSee('Show more');

        $this->assertCount(4, $widget->viewData('assigned'));
        $this->assertSame(5, $widget->viewData('assignedTotal'));
    }

    public function test_accepting_an_overdue_invite_from_the_dashboard_keeps_it_overdue(): void
    {
        $invite = $this->assignedTask($this->enableTasks(), TaskAttendeeStatus::NeedsAction, [
            'summary' => 'Please accept overdue',
            'due_at' => now()->subDay(),
        ]);

        Livewire::test(OverdueTasksWidget::class)
            ->assertSee('Please accept overdue')
            ->callAction('respondTaskAccepted', arguments: ['task' => (string) $invite->id])
            ->assertHasNoErrors()
            ->assertDispatched('dashboard-updated')
            ->assertSee('Please accept overdue')
            ->assertDontSee('Can you take this on?');

        $this->assertSame(TaskAttendeeStatus::Accepted, $invite->fresh()->attendance?->status);
        Livewire::test(NeedsResponseWidget::class)->assertDontSee('Please accept overdue');
        Livewire::test(AssignedTasksWidget::class)->assertDontSee('Please accept overdue');
        Livewire::test(OverdueTasksWidget::class)->assertSee('Please accept overdue');
    }

    public function test_completing_a_task_from_the_dashboard_refreshes_sections(): void
    {
        $task = $this->assignedTask($this->enableTasks(), TaskAttendeeStatus::Accepted, [
            'summary' => 'Toggle me',
            'due_at' => now()->addDay(),
        ]);

        $widget = Livewire::test(AssignedTasksWidget::class)
            ->assertSee('Toggle me')
            ->call('toggleTaskComplete', (string) $task->id)
            ->assertDispatched('dashboard-updated')
            ->assertDontSee('Your tasks');

        $this->assertTrue($task->fresh()->isComplete());
        Livewire::test(AllCaughtUpWidget::class)->assertSee("You're all caught up");

        $widget
            ->call('undoTaskComplete', (string) $task->id)
            ->assertDispatched('dashboard-updated')
            ->assertSee('Your tasks')
            ->assertSee('Toggle me');

        $this->assertFalse($task->fresh()->isComplete());
    }

    private function enableTasks(?Team $team = null): Team
    {
        $team ??= $this->member->teams()->firstOrFail();
        $team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();

        return $team->fresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function assignedTask(Team $team, TaskAttendeeStatus $status, array $attributes = []): Task
    {
        $task = Task::factory()->forTeam($team)->create($attributes);

        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $this->member->id,
            'status' => $status,
        ]);

        return $task->fresh(['attendance', 'team']);
    }
}
