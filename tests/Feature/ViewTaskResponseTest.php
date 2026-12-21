<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskAttendeeStatus;
use App\Filament\Teams\Resources\Tasks\Pages\ViewTask;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class ViewTaskResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_respond_choices_omit_the_current_answer(): void
    {
        [$team, $member, $task] = $this->assignedTask(TaskAttendeeStatus::Accepted);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionHidden('respondTaskAccepted')
            ->assertActionVisible('respondTaskDeclined')
            ->assertSee(__('Accepted'));

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->callAction('respondTaskDeclined')
            ->assertHasNoErrors();

        $this->assertSame(
            TaskAttendeeStatus::Declined,
            $task->fresh()->attendance?->status,
        );

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionVisible('respondTaskAccepted')
            ->assertActionHidden('respondTaskDeclined')
            ->assertSee(__('Declined'))
            ->callAction('respondTaskAccepted')
            ->assertHasNoErrors();

        $this->assertSame(
            TaskAttendeeStatus::Accepted,
            $task->fresh()->attendance->status,
        );
    }

    public function test_awaiting_response_shows_accept_and_decline(): void
    {
        [$team, $member, $task] = $this->assignedTask(TaskAttendeeStatus::NeedsAction);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionVisible('respondTaskAccepted')
            ->assertActionVisible('respondTaskDeclined')
            ->assertSee(__('Awaiting response'))
            ->callAction('respondTaskAccepted')
            ->assertHasNoErrors()
            ->assertSee(__('Accepted'));

        $this->assertSame(
            TaskAttendeeStatus::Accepted,
            $task->fresh()->attendance?->status,
        );
    }

    public function test_respond_actions_follow_the_respond_as_assignee_gate(): void
    {
        [$team, $member, $task] = $this->assignedTask(TaskAttendeeStatus::NeedsAction);
        $other = User::factory()->teamMember($team)->create();
        $manager = User::factory()->teamManager($team)->create();

        Filament::setCurrentPanel('teams');

        $this->actingAs($member);
        Filament::setTenant($team);
        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionVisible('respondTaskAccepted');

        $this->actingAs($other);
        Filament::setTenant($team);
        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionHidden('respondTaskAccepted');

        $this->actingAs($manager);
        Filament::setTenant($team);
        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionHidden('respondTaskAccepted');
    }

    /**
     * @return array{0: Team, 1: User, 2: Task}
     */
    private function assignedTask(TaskAttendeeStatus $status): array
    {
        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->create([
            'summary' => 'Replace pads',
        ]);

        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $member->id,
            'status' => $status,
        ]);

        return [$team, $member, $task->fresh(['attendance', 'team'])];
    }
}
