<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TeamFeature;
use App\Models\Booking;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class PreviewTasksSeeder extends Seeder
{
    public function run(): void
    {
        $climbingTeam = Team::query()->where('slug', 'climbing')->firstOrFail();
        $climbingTeam->enableFeature(TeamFeature::Tasks, $climbingTeam->featureActivatedAt(TeamFeature::Tasks));
        $climbingTeam->save();

        $foxCovertsVenue = Venue::query()
            ->where('name', 'Fox Coverts Campsite')
            ->firstOrFail();

        $towerSettingBooking = $this->previewBooking($climbingTeam, 'Preview fixture: tower-setting');
        $kitInspectionBooking = $this->previewBooking($climbingTeam, 'Preview fixture: kit-inspection');
        $climbingManager = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();

        $washHoldsTask = $this->seedTask([
            'summary' => 'Wash Climbing Holds',
            'team_id' => $climbingTeam->id,
            'venue_id' => $foxCovertsVenue->id,
            'priority' => TaskPriority::High,
            'status' => TaskStatus::NeedsAction,
            'due_at' => $towerSettingBooking->start_at->copy()
                ->setDate($towerSettingBooking->start_at->year, 3, 1)
                ->setTime(10, 0),
        ]);

        $inspectTask = $this->seedTask([
            'summary' => 'Inspect Kit',
            'team_id' => $climbingTeam->id,
            'venue_id' => $foxCovertsVenue->id,
            'priority' => TaskPriority::Medium,
            'status' => TaskStatus::NeedsAction,
            'due_at' => $kitInspectionBooking->start_at->copy()
                ->setDate($kitInspectionBooking->start_at->year, 1, 31)
                ->setTime(17, 0),
        ], $climbingManager, TaskAttendeeStatus::Accepted);

        $this->seedTask([
            'summary' => 'Order new signs',
            'team_id' => $climbingTeam->id,
            'venue_id' => $foxCovertsVenue->id,
            'priority' => TaskPriority::Low,
            'status' => TaskStatus::InProcess,
            'started_at' => now()->subHour(),
        ]);

        $towerSettingBooking->attachTask($washHoldsTask);
        $kitInspectionBooking->attachTask($inspectTask);
    }

    private function previewBooking(Team $team, string $fixtureIdentity): Booking
    {
        return Booking::query()
            ->whereBelongsTo($team)
            ->where('lead_instructor_notes', $fixtureIdentity)
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereFuture('end_at')
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedTask(
        array $attributes,
        ?User $assignedTo = null,
        TaskAttendeeStatus $status = TaskAttendeeStatus::NeedsAction,
    ): Task {
        $task = Task::query()->firstOrCreate(
            Arr::only($attributes, ['team_id', 'summary', 'due_at']),
            Arr::except($attributes, ['team_id', 'summary', 'due_at'])
        );
        if ($assignedTo instanceof User) {
            $task->attendance()->updateOrCreate([], [
                'user_id' => $assignedTo->id,
                'status' => $status->value,
            ]);
        }

        return $task;
    }
}
