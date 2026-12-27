<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\MembershipRole;
use App\Enums\TaskAttendeeStatus;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Support\MemberVisibleTasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MemberVisibleTasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_groups_put_overdue_then_invites_then_remaining_open_tasks(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => ['tasks' => true]])->save();
        $teammate = User::factory()->teamMember($team)->create();

        $overdueMine = $this->task($team, 'Overdue pads', now()->subDay());
        $this->attend($overdueMine, $member, TaskAttendeeStatus::Accepted);

        $overdueTheirs = $this->task($team, 'Overdue theirs', now()->subHours(3));
        $this->attend($overdueTheirs, $teammate, TaskAttendeeStatus::Accepted);

        $invite = $this->task($team, 'Check ropes', now()->addDay());
        $this->attend($invite, $member, TaskAttendeeStatus::NeedsAction);

        $unassigned = $this->task($team, 'Nobody', now()->addDays(2));
        $declined = $this->task($team, 'Declined job', now()->addDays(3));
        $this->attend($declined, $member, TaskAttendeeStatus::Declined);

        Task::factory()->forTeam($team)->completed()->create(['summary' => 'Done already']);

        $grouped = MemberVisibleTasks::grouped($member);

        $this->assertSame(
            ['Overdue pads', 'Overdue theirs'],
            $grouped['overdue']->pluck('summary')->all(),
        );
        $this->assertSame(['Check ropes'], $grouped['invites']->pluck('summary')->all());
        $this->assertEqualsCanonicalizing(
            ['Nobody', 'Declined job'],
            $grouped['open']->pluck('summary')->all(),
        );
        $this->assertTrue($grouped['open']->contains(fn (Task $task): bool => $task->is($unassigned)));
    }

    public function test_an_unknown_team_id_returns_no_tasks(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['features' => ['tasks' => true]])->save();
        $this->task($team, 'Visible');

        $grouped = MemberVisibleTasks::grouped($member, '01hzzzzzzzzzzzzzzzzzzzzzzz');

        $this->assertTrue($grouped['overdue']->isEmpty());
        $this->assertTrue($grouped['invites']->isEmpty());
        $this->assertTrue($grouped['open']->isEmpty());
    }

    public function test_tasks_enabled_teams_are_current_memberships_only(): void
    {
        $member = User::factory()->create();
        $enabled = Team::factory()->withTasks()->create(['name' => 'Climbing']);
        $disabled = Team::factory()->create(['name' => 'Social']);
        $left = Team::factory()->withTasks()->create(['name' => 'Former']);
        $other = Team::factory()->withTasks()->create(['name' => 'Kayaking']);

        $enabled->grant($member, MembershipRole::Member);
        $disabled->grant($member, MembershipRole::Member);
        $left->grant($member, MembershipRole::Member);
        $left->recordLeft($member);

        $admin = User::factory()->systemAdmin()->create();

        $this->assertSame(
            ['Climbing'],
            MemberVisibleTasks::tasksEnabledTeams($member)->pluck('name')->all(),
        );
        $this->assertSame([], MemberVisibleTasks::tasksEnabledTeams($admin)->pluck('name')->all());
        $this->assertTrue(MemberVisibleTasks::query($admin)->doesntExist());
        $this->assertFalse(
            MemberVisibleTasks::query($admin)->where('team_id', $other->id)->exists(),
        );
    }

    private function task(Team $team, string $summary, mixed $dueAt = null): Task
    {
        return Task::factory()->forTeam($team)->create([
            'summary' => $summary,
            'due_at' => $dueAt,
        ]);
    }

    private function attend(Task $task, User $user, TaskAttendeeStatus $status): void
    {
        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'status' => $status,
        ]);
    }
}
