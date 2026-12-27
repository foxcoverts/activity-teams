<?php

declare(strict_types=1);

namespace Tests\Feature\Member;

use App\Enums\MembershipRole;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TeamFeature;
use App\Filament\Member\Resources\Tasks\Pages\ListTasks;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Filament\Teams\Resources\Tasks\TaskResource as TeamsTaskResource;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class TaskResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
    }

    public function test_the_member_task_list_shows_assigned_open_tasks_across_teams_with_team_filter(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();

        $second = Team::factory()->withTasks()->create(['name' => 'Second Team']);
        $second->grant($member, MembershipRole::Member);

        $mine = Task::factory()->forTeam($team)->create([
            'summary' => 'Mine on first',
            'due_at' => now()->addDays(2),
        ]);
        TaskAttendance::query()->create([
            'task_id' => $mine->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);

        $invite = Task::factory()->forTeam($second)->create([
            'summary' => 'Invite on second',
            'due_at' => now()->addDay(),
        ]);
        TaskAttendance::query()->create([
            'task_id' => $invite->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::NeedsAction,
        ]);

        $declined = Task::factory()->forTeam($team)->create(['summary' => 'Declined']);
        TaskAttendance::query()->create([
            'task_id' => $declined->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Declined,
        ]);

        $unassigned = Task::factory()->forTeam($team)->create(['summary' => 'Nobody']);

        $this->actingAs($member);

        Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$invite, $mine], inOrder: true)
            ->assertCanNotSeeTableRecords([$declined, $unassigned])
            ->assertTableColumnStateSet('team.name', $team->name, $mine)
            ->filterTable('team_id', $team->id)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$invite]);

        $this->assertSame(
            TeamsTaskResource::getUrl('view', ['record' => $mine], panel: 'teams', tenant: $team),
            TaskResource::viewUrl($mine->fresh('team')),
        );
    }

    public function test_the_all_tab_shows_in_scope_tasks_including_unassigned_and_declined(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();

        $mine = Task::factory()->forTeam($team)->create(['summary' => 'Mine']);
        TaskAttendance::query()->create([
            'task_id' => $mine->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);

        $declined = Task::factory()->forTeam($team)->create(['summary' => 'Declined']);
        TaskAttendance::query()->create([
            'task_id' => $declined->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Declined,
        ]);

        $unassigned = Task::factory()->forTeam($team)->create(['summary' => 'Nobody']);

        $this->actingAs($member);

        Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$declined, $unassigned])
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$mine, $declined, $unassigned])
            ->assertSee(__('Unassigned'));
    }

    public function test_the_team_filter_is_hidden_when_the_member_has_one_tasks_enabled_team(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();

        $this->actingAs($member);

        Livewire::test(ListTasks::class)
            ->assertTableFilterHidden('team_id');
    }

    public function test_team_filter_options_are_current_tasks_enabled_memberships(): void
    {
        $member = User::factory()->create();
        $enabled = Team::factory()->withTasks()->create(['name' => 'Climbing']);
        $second = Team::factory()->withTasks()->create(['name' => 'Kayaking']);
        $disabled = Team::factory()->create(['name' => 'Social']);
        $left = Team::factory()->withTasks()->create(['name' => 'Former']);
        $enabled->grant($member, MembershipRole::Member);
        $second->grant($member, MembershipRole::Member);
        $disabled->grant($member, MembershipRole::Member);
        $left->grant($member, MembershipRole::Member);
        $left->recordLeft($member);

        $this->actingAs($member);

        Livewire::test(ListTasks::class)
            ->assertTableFilterVisible('team_id')
            ->assertTableFilterExists(
                'team_id',
                fn ($filter): bool => array_values($filter->getOptions()) === ['Climbing', 'Kayaking'],
            );
    }

    public function test_a_system_admin_who_is_not_a_member_does_not_see_that_teams_tasks(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Secret kit check']);

        $own = Team::factory()->withTasks()->create(['name' => 'Admin climbing']);
        $own->grant($admin, MembershipRole::Member);
        $ownTask = Task::factory()->forTeam($own)->create(['summary' => 'Admin team task']);
        TaskAttendance::query()->create([
            'task_id' => $ownTask->id,
            'user_id' => $admin->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$ownTask])
            ->assertCanNotSeeTableRecords([$task])
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$ownTask])
            ->assertCanNotSeeTableRecords([$task])
            ->assertTableFilterHidden('team_id');
    }

    public function test_an_out_of_scope_team_filter_shows_no_rows_and_keeps_the_tabs(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();
        $second = Team::factory()->withTasks()->create(['name' => 'Second Team']);
        $second->grant($member, MembershipRole::Member);
        $other = Team::factory()->withTasks()->create(['name' => 'Other Team']);

        $mine = Task::factory()->forTeam($team)->create(['summary' => 'Mine on first']);
        TaskAttendance::query()->create([
            'task_id' => $mine->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);

        $this->actingAs($member);

        Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$mine])
            ->filterTable('team_id', $other->id)
            ->assertCanNotSeeTableRecords([$mine])
            ->assertSee(__('Assigned'))
            ->assertSee(__('All'))
            ->assertTableFilterVisible('team_id')
            ->set('activeTab', 'all')
            ->assertSee(__('Assigned'))
            ->assertSee(__('All'));
    }

    public function test_assignees_can_complete_a_task_from_the_member_list(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();

        $task = Task::factory()->forTeam($team)->create(['summary' => 'Finish me']);
        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);

        $this->actingAs($member);

        Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$task])
            ->call('toggleTaskComplete', $task->id)
            ->assertSuccessful()
            ->assertNotified(__('Marked complete.'))
            ->assertCanNotSeeTableRecords([$task]);

        $this->assertTrue($task->fresh()->isComplete());

        Livewire::test(ListTasks::class)
            ->call('undoTaskComplete', (string) $task->id)
            ->assertSuccessful()
            ->assertNotified(__('Marked incomplete.'))
            ->assertCanSeeTableRecords([$task]);

        $this->assertFalse($task->fresh()->isComplete());
    }
}
