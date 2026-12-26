<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TeamFeature;
use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Support\Tables\PersonFilter;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\Bookings\Schemas\BookingForm;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Filament\Teams\Resources\Tasks\Pages\CreateTask;
use App\Filament\Teams\Resources\Tasks\Pages\EditTask;
use App\Filament\Teams\Resources\Tasks\Pages\ListTasks;
use App\Filament\Teams\Resources\Tasks\Pages\ViewTask;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Livewire\BookingTasks;
use App\Livewire\TaskRelatedBookings;
use App\Models\Booking;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Support\Avatars;
use App\Support\TaskIcsFactory;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

final class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_tasks_nav_and_list_are_hidden_when_the_team_feature_is_off(): void
    {
        $team = Team::factory()->create();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        $this->get(TaskResource::getUrl('index', tenant: $team))->assertForbidden();
        $this->assertFalse(TaskResource::canAccess());
    }

    public function test_create_and_edit_actions_link_to_task_pages(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $task = Task::factory()->forTeam($team)->create();

        $this->actingAs($manager);

        Livewire::test(ListTasks::class)
            ->assertActionHasUrl(
                'create',
                TaskResource::getUrl('create', panel: 'teams', tenant: $team),
            )
            ->assertActionHasUrl(
                TestAction::make('edit')->table($task),
                TaskResource::getUrl('edit', ['record' => $task], panel: 'teams', tenant: $team),
            );
    }

    public function test_active_task_filters_show_enum_icons_and_clear_independently(): void
    {
        $team = Team::factory()->withTasks()->create();
        $this->actingAs(User::factory()->teamManager($team)->create());
        $urgent = Task::factory()->forTeam($team)->highPriority()->create();
        $started = Task::factory()->forTeam($team)->inProcess()->create();
        $completed = Task::factory()->forTeam($team)->completed()->create();

        $list = Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$urgent, $started])
            ->assertCanNotSeeTableRecords([$completed])
            ->filterTable('priority', '1')
            ->assertCanSeeTableRecords([$urgent])
            ->assertCanNotSeeTableRecords([$started, $completed]);

        $indicators = $list->instance()->getTable()->getFilterIndicators();
        $this->assertCount(2, $indicators);
        [$status, $priority] = $indicators;
        $this->assertSame(2, substr_count($this->renderedText($status->getLabel()), '<svg'));
        $this->assertSame(TaskPriority::High->getColor(), $priority->getColor());
        $list->assertSeeHtml($this->renderedText($status->getLabel()))
            ->assertSeeHtml($this->renderedText($priority->getLabel()))
            ->removeTableFilter('priority')
            ->assertDontSeeHtml($this->renderedText($priority->getLabel()))
            ->assertCanSeeTableRecords([$urgent, $started])
            ->assertCanNotSeeTableRecords([$completed])
            ->removeTableFilter('status')
            ->assertCanSeeTableRecords([$urgent, $started, $completed]);

        $this->assertSame([], $list->instance()->getTable()->getFilterIndicators());
    }

    public function test_the_assignee_filter_lists_only_people_assigned_a_task_on_this_team(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $assignee = User::factory()->teamMember($team)->create(['name' => 'Task Assignee']);
        $unrelated = User::factory()->teamMember($team)->create(['name' => 'No Tasks']);
        $otherTeam = Team::factory()->withTasks()->create();
        $elsewhere = User::factory()->teamMember($otherTeam)->create(['name' => 'Other Team']);

        $assigned = Task::factory()->forTeam($team)->create();
        $assigned->attendance()->create(['user_id' => $assignee->id]);
        $otherTask = Task::factory()->forTeam($otherTeam)->create();
        $otherTask->attendance()->create(['user_id' => $elsewhere->id]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        /** @var PersonFilter $filter */
        $filter = Livewire::test(ListTasks::class)
            ->instance()
            ->getTable()
            ->getFilter('assignee');

        $names = $filter
            ->getRelationshipQuery()
            ->pluck('name');

        $this->assertTrue($names->contains($assignee->name));
        $this->assertFalse($names->contains($unrelated->name));
        $this->assertFalse($names->contains($elsewhere->name));

        $field = $filter->getFormField();
        $this->assertInstanceOf(PersonSelect::class, $field);

        $avatarUrl = Avatars::userUrl($assignee, 64);
        $label = $field->getOptionLabelFromRecord($assignee);

        $this->assertStringContainsString('Task Assignee', $label);
        $this->assertStringContainsString(e($avatarUrl), $label);
    }

    public function test_the_assignee_filter_shows_only_that_persons_tasks(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $assignee = User::factory()->teamMember($team)->create();
        $other = User::factory()->teamMember($team)->create();
        $theirs = Task::factory()->forTeam($team)->create(['summary' => 'Their task']);
        $someoneElse = Task::factory()->forTeam($team)->create(['summary' => 'Other task']);
        $unassigned = Task::factory()->forTeam($team)->create(['summary' => 'Open task']);
        $theirs->attendance()->create(['user_id' => $assignee->id]);
        $someoneElse->attendance()->create(['user_id' => $other->id]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ListTasks::class)
            ->filterTable('assignee', $assignee->id)
            ->assertCanSeeTableRecords([$theirs])
            ->assertCanNotSeeTableRecords([$someoneElse, $unassigned]);
    }

    public function test_the_assignee_filter_none_option_shows_unassigned_tasks(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $assignee = User::factory()->teamMember($team)->create();
        $assigned = Task::factory()->forTeam($team)->create(['summary' => 'Assigned task']);
        $unassigned = Task::factory()->forTeam($team)->create(['summary' => 'Open task']);
        $assigned->attendance()->create(['user_id' => $assignee->id]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ListTasks::class)
            ->filterTable('assignee', '__empty')
            ->assertCanSeeTableRecords([$unassigned])
            ->assertCanNotSeeTableRecords([$assigned]);
    }

    public function test_managers_can_create_and_members_can_complete_tasks_when_enabled(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        $venue = Venue::factory()->create();
        $team->addVenue($venue);

        Livewire::test(CreateTask::class)
            ->fillForm([
                'summary' => 'Check bolts',
                'priority' => 1,
                'venue_id' => $venue->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $task = Task::query()->where('summary', 'Check bolts')->first();
        $this->assertInstanceOf(Task::class, $task);
        $this->assertSame($team->id, $task->team_id);
        $this->assertSame($venue->id, $task->venue_id);
        $this->assertSame(TaskStatus::NeedsAction, $task->status);

        $this->actingAs($member);
        Filament::setTenant($team);

        Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$task])
            ->assertSeeHtml('fi-icon')
            ->assertSee('High')
            ->call('toggleTaskComplete', $task->id)
            ->assertSuccessful();

        $this->assertTrue($task->fresh()->isComplete());
        $this->assertSame(TaskStatus::Completed, $task->fresh()->status);
    }

    public function test_booking_tasks_panel_supports_add_new_existing_and_remove(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $booking = Booking::factory()->forTeam($team)->create();
        $existing = Task::factory()->forTeam($team)->create(['summary' => 'Existing task']);

        $this->actingAs($manager);

        Livewire::test(BookingTasks::class, ['record' => $booking])
            ->assertSee('Tasks')
            ->callAction('addExisting', data: ['task_id' => $existing->id])
            ->assertNotified();

        $this->assertTrue($booking->fresh()->tasks()->whereKey($existing)->exists());

        Livewire::test(BookingTasks::class, ['record' => $booking->fresh()])
            ->callAction('addNew', data: [
                'summary' => 'Brand new task',
                'priority' => 5,
                'venue_id' => $booking->venue_id,
            ])
            ->assertNotified();

        $created = Task::query()->where('summary', 'Brand new task')->first();
        $this->assertInstanceOf(Task::class, $created);
        $this->assertSame($booking->venue_id, $created->venue_id);
        $this->assertTrue($booking->fresh()->tasks()->whereKey($created)->exists());

        Livewire::test(BookingTasks::class, ['record' => $booking->fresh()])
            ->call('remove', $existing->id)
            ->assertSuccessful();

        $this->assertFalse($booking->fresh()->tasks()->whereKey($existing)->exists());
    }

    public function test_booking_tasks_panel_shows_assignee_avatar_with_tooltip(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $assignee = User::factory()->teamMember($team)->create(['name' => 'Alex Climber']);
        $booking = Booking::factory()->forTeam($team)->create();

        $assigned = Task::factory()->forTeam($team)->create(['summary' => 'Check ropes']);
        $assigned->attendance()->create([
            'user_id' => $assignee->id,
        ]);

        $unassigned = Task::factory()->forTeam($team)->create(['summary' => 'Pack helmets']);

        $booking->attachTask($assigned);
        $booking->attachTask($unassigned);

        $this->actingAs($manager);

        Livewire::test(BookingTasks::class, ['record' => $booking])
            ->assertSee('Check ropes')
            ->assertSee('Pack helmets')
            ->assertSeeHtml('alt="Alex Climber"')
            ->assertSeeHtml('fi-avatar')
            ->assertSeeHtml('size-5')
            ->assertSeeHtml('x-tooltip.raw="Assigned to: Alex Climber"');
    }

    public function test_managers_can_create_a_task_at_a_private_other_venue(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(CreateTask::class)
            ->fillForm([
                'summary' => 'Private venue task',
                'priority' => 5,
                'venue_id' => BookingForm::OTHER_VENUE,
                'name' => 'Temporary store cupboard',
                'street' => '1 High Street',
                'city' => 'Leicester',
                'postcode' => 'LE1 1AA',
                'country' => 'GB',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $task = Task::query()->where('summary', 'Private venue task')->first();
        $this->assertInstanceOf(Task::class, $task);

        $privateVenue = Venue::query()->onlyPrivate()
            ->where('task_id', $task->id)
            ->whereKey($task->venue_id)
            ->first();

        $this->assertInstanceOf(Venue::class, $privateVenue);
        $this->assertSame('Temporary store cupboard', $privateVenue->name);
        $this->assertFalse($team->venues()->whereKey($privateVenue->id)->exists());
    }

    public function test_managers_can_create_and_clear_tasks_without_a_venue(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(CreateTask::class)
            ->fillForm([
                'summary' => 'No venue task',
                'priority' => 5,
                'venue_id' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $task = Task::query()->where('summary', 'No venue task')->first();
        $this->assertInstanceOf(Task::class, $task);
        $this->assertNull($task->venue_id);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSuccessful()
            ->assertDontSee(__('Location'))
            ->assertDontSee('View Map');

        $ics = resolve(TaskIcsFactory::class)->make([$task->fresh(['venue', 'bookings', 'attendance'])], 'Tasks');
        $this->assertStringContainsString('BEGIN:VTODO', $ics);
        $this->assertStringNotContainsString('LOCATION', $ics);

        $venue = Venue::factory()->create();
        $team->addVenue($venue);
        $task->update(['venue_id' => $venue->id]);

        Livewire::test(EditTask::class, ['record' => $task->getRouteKey()])
            ->fillForm([
                'venue_id' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($task->fresh()->venue_id);
    }

    public function test_task_view_shows_location_and_map_when_the_venue_has_a_pin(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $venue = Venue::factory()->located()->create([
            'name' => 'Pinned Hall',
            'street' => '1 High Street',
            'city' => 'Leicester',
            'postcode' => 'LE1 1AA',
            'country' => 'GB',
        ]);
        $team->addVenue($venue);
        $task = Task::factory()->forTeam($team)->create([
            'venue_id' => $venue->id,
        ]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSuccessful()
            ->assertSee(__('Location'))
            ->assertSee('Pinned Hall')
            ->assertSee('View Map')
            ->assertActionVisible(TestAction::make('map')->schemaComponent('location'))
            ->mountAction(TestAction::make('map')->schemaComponent('location'))
            ->assertMountedActionModalSee('Pinned Hall');

        $this->actingAs($member);
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSee('View Map')
            ->assertActionVisible(TestAction::make('map')->schemaComponent('location'))
            ->mountAction(TestAction::make('map')->schemaComponent('location'))
            ->assertMountedActionModalSee('Pinned Hall');
    }

    public function test_task_view_map_action_is_hidden_when_the_venue_has_no_pin(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $venue = Venue::factory()->create([
            'name' => 'Unpinned Hall',
            'street' => '2 High Street',
            'city' => 'Leicester',
            'postcode' => 'LE1 1BB',
            'country' => 'GB',
        ]);
        $team->addVenue($venue);
        $task = Task::factory()->forTeam($team)->create([
            'venue_id' => $venue->id,
        ]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSuccessful()
            ->assertSee(__('Location'))
            ->assertSee('Unpinned Hall')
            ->assertDontSee('View Map')
            ->assertActionDoesNotExist(TestAction::make('map')->schemaComponent('location'));

        $this->actingAs($member);
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertDontSee('View Map')
            ->assertActionDoesNotExist(TestAction::make('map')->schemaComponent('location'));
    }

    public function test_clearing_venue_deletes_a_private_task_venue(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(CreateTask::class)
            ->fillForm([
                'summary' => 'Clear private venue',
                'priority' => 5,
                'venue_id' => BookingForm::OTHER_VENUE,
                'name' => 'Temporary store cupboard',
                'street' => '1 High Street',
                'city' => 'Leicester',
                'postcode' => 'LE1 1AA',
                'country' => 'GB',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $task = Task::query()->where('summary', 'Clear private venue')->first();
        $this->assertInstanceOf(Task::class, $task);
        $privateVenueId = $task->venue_id;
        $this->assertNotNull($privateVenueId);

        Livewire::test(EditTask::class, ['record' => $task->getRouteKey()])
            ->fillForm([
                'venue_id' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($task->fresh()->venue_id);
        $this->assertNull(Venue::query()->withPrivate()->find($privateVenueId));
    }

    public function test_complete_and_cancel_actions_drive_task_status(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $task = Task::factory()->forTeam($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionVisible('startTask')
            ->callAction('startTask');

        $this->assertSame(TaskStatus::InProcess, $task->fresh()->status);
        $this->assertInstanceOf(Carbon::class, $task->fresh()->started_at);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionHidden('startTask')
            ->callAction('completeTask');

        $this->assertSame(TaskStatus::Completed, $task->fresh()->status);
        $this->assertInstanceOf(Carbon::class, $task->fresh()->completed_at);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->callAction('reopenTask');

        $this->assertSame(TaskStatus::NeedsAction, $task->fresh()->status);
        $this->assertNull($task->fresh()->completed_at);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->callAction('cancelTask');

        $this->assertTrue($task->fresh()->isCancelled());
    }

    public function test_delete_is_only_available_for_a_cancelled_task(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $open = Task::factory()->forTeam($team)->create();
        $cancelled = Task::factory()->forTeam($team)->cancelled()->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        $this->assertFalse($manager->can('delete', $open));
        $this->assertTrue($manager->can('delete', $cancelled));

        Livewire::test(EditTask::class, ['record' => $open->getRouteKey()])
            ->assertActionHidden('delete');

        Livewire::test(ViewTask::class, ['record' => $cancelled->getRouteKey()])
            ->assertActionVisible('delete');
    }

    public function test_task_view_shows_recent_activity_timeline(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->withApostropheInName("Manager O'Brien")->teamManager($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        $task = Task::factory()->forTeam($team)->create(['summary' => 'Timeline task']);
        $memberUrl = MemberResource::getUrl('view', ['record' => $manager], panel: 'teams', tenant: $team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSee('Recent activity')
            ->assertSeeHtml('created the task')
            ->assertSeeHtml('href="'.$memberUrl.'"')
            ->assertSeeHtml($manager->name)
            ->assertDontSeeHtml('O&amp;#039;Brien');

        $task->markCompleted();

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSee('Recent activity')
            ->assertSeeHtml('status');
    }

    public function test_task_note_changes_name_the_field_without_dumping_the_text(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($manager);
        Filament::setTenant($team);

        $task = Task::factory()->forTeam($team)->create([
            'description' => 'Previous task notes should not appear in the timeline.',
        ]);
        $task->description = 'Current task notes live on the task itself.';
        $task->save();

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSeeHtml('updated the <strong>notes</strong>')
            ->assertDontSee('Previous task notes should not appear in the timeline.')
            ->assertDontSee('changed the notes from');
    }

    public function test_complete_control_toggles_between_open_completed_and_cancelled(): void
    {
        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->inProcess()->create();

        $this->actingAs($member);
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->call('toggleTaskComplete', $task->id)
            ->assertSuccessful();

        $this->assertSame(TaskStatus::Completed, $task->fresh()->status);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->call('toggleTaskComplete', $task->id)
            ->assertSuccessful();

        $this->assertSame(TaskStatus::NeedsAction, $task->fresh()->status);

        $task->markCancelled();

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->call('toggleTaskComplete', $task->id)
            ->assertSuccessful();

        $this->assertSame(TaskStatus::NeedsAction, $task->fresh()->status);
    }

    public function test_booking_tasks_panel_is_hidden_when_feature_off(): void
    {
        $team = Team::factory()->create();
        $manager = User::factory()->teamManager($team)->create();
        $booking = Booking::factory()->forTeam($team)->create();

        $this->assertFalse(BookingTasks::shouldShowPanel($booking, $manager));
    }

    public function test_task_related_bookings_default_to_future_and_can_show_past(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $future = Booking::factory()->forTeam($team)->create([
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addHours(2),
        ]);
        $past = Booking::factory()->forTeam($team)->create([
            'start_at' => now()->subDays(5),
            'end_at' => now()->subDays(5)->addHours(2),
        ]);

        $task->attachBooking($future);
        $task->attachBooking($past);

        $this->actingAs($manager);

        Livewire::test(TaskRelatedBookings::class, ['record' => $task])
            ->assertSee($future->relatedLabel())
            ->assertDontSee($past->relatedLabel())
            ->call('toggleShowPast')
            ->assertSee($past->relatedLabel());
    }

    public function test_task_notes_render_as_markdown_on_the_view(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $task = Task::factory()->forTeam($team)->create([
            'description' => "Check the **bolts**.\n\n- Bring a wrench",
        ]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertSuccessful()
            ->assertSeeHtml('<strong>bolts</strong>')
            ->assertSeeHtml('<li>Bring a wrench</li>');
    }

    public function test_task_list_shows_a_plain_notes_summary_under_the_title(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        Task::factory()->forTeam($team)->create([
            'summary' => 'Pad check',
            'description' => "Check the **bolts**.\n\nBring a wrench",
        ]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ListTasks::class)
            ->assertSuccessful()
            ->assertSee('Pad check')
            ->assertSee('Check the bolts. Bring a wrench')
            ->assertDontSee('**bolts**')
            ->assertSeeHtml('fi-wrapped');
    }

    public function test_tasks_and_everything_feeds_include_vtodo_and_related_to(): void
    {
        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create([
            'feed_token' => User::generateToken(),
        ]);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $task = Task::factory()->forTeam($team)->create([
            'summary' => 'Feed task',
            'priority' => 1,
            'description' => 'Replace the **signs**.',
            'due_at' => null,
        ]);
        $task->attachBooking($booking);

        $tasksFeed = str_replace("\r\n ", '', $this->get(route('task.ics', $member))
            ->assertOk()
            ->content());

        $this->assertStringContainsString('BEGIN:VTODO', $tasksFeed);
        $this->assertStringContainsString('SUMMARY:Feed task', $tasksFeed);
        $this->assertStringContainsString('DESCRIPTION:Replace the signs.', $tasksFeed);
        $this->assertStringNotContainsString('DESCRIPTION:Replace the **signs**.', $tasksFeed);
        $this->assertStringContainsString('X-ALT-DESC;FMTTYPE=text/html:', $tasksFeed);
        $this->assertStringContainsString('<strong>signs</strong>', $tasksFeed);
        $this->assertStringContainsString('RELATED-TO', $tasksFeed);
        $this->assertStringContainsString($booking->uid, $tasksFeed);

        $everything = str_replace("\r\n ", '', $this->get(route('calendar.everything.ics', $member))
            ->assertOk()
            ->content());

        $this->assertStringContainsString('BEGIN:VEVENT', $everything);
        $this->assertStringContainsString('BEGIN:VTODO', $everything);
    }

    public function test_view_booking_embeds_tasks_panel_when_feature_enabled(): void
    {
        $team = Team::factory()->withTasks()->create();
        $manager = User::factory()->teamManager($team)->create();
        $booking = Booking::factory()->forTeam($team)->create();
        Task::factory()->forTeam($team)->create()->attachBooking($booking);

        $this->actingAs($manager);
        Filament::setTenant($team);

        $page = Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertSuccessful();

        $this->assertSeeLivewireIn($page, BookingTasks::class);
    }

    public function test_team_features_toggle_persists_tasks_flag(): void
    {
        $team = Team::factory()->create(['features' => []]);
        $this->assertFalse($team->featureEnabled(TeamFeature::Tasks));

        $team->enableFeature(TeamFeature::Tasks);
        $team->save();

        $this->assertTrue($team->fresh()->featureEnabled(TeamFeature::Tasks));
    }
}
