<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\TeamFeature;
use App\Enums\WeatherCondition;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\BookingDebrief;
use App\Models\EquipmentSet;
use App\Models\EquipmentSetGroup;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;

class PreviewDebriefSeeder extends Seeder
{
    public function run(): void
    {
        $team = Team::query()->where('slug', 'climbing')->firstOrFail();
        $climbingActivity = Activity::query()->where('name', 'Climbing')->firstOrFail();
        $abseilingActivity = Activity::query()->where('name', 'Abseiling')->firstOrFail();

        $equipmentGroup = $this->ensureGroup($team, 'Equipment');
        $ropesGroup = $this->ensureGroup($team, 'Ropes');

        $climbingSetA = $this->ensureEquipmentSet($team, $equipmentGroup, 'Climbing Set A', $climbingActivity);
        $this->ensureEquipmentSet($team, $equipmentGroup, 'Climbing Set B', $climbingActivity);
        $this->ensureEquipmentSet($team, $equipmentGroup, 'Abseiling Set', $abseilingActivity);
        $climbingRopeA = $this->ensureEquipmentSet($team, $ropesGroup, 'Climbing Rope A', $climbingActivity);
        $this->ensureEquipmentSet($team, $ropesGroup, 'Climbing Rope B', $climbingActivity);
        $this->ensureEquipmentSet($team, $ropesGroup, 'Abseiling Rope', $abseilingActivity);
        $this->ensureEquipmentSet($team, $ropesGroup, 'Safety Rope', $abseilingActivity);

        $booking = Booking::query()
            ->whereBelongsTo($team)
            ->where('lead_instructor_notes', PreviewBookingsSeeder::DEBRIEF_BOOKING_FIXTURE_IDENTITY)
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->wherePast('end_at')
            ->firstOrFail();

        if ($booking->start_at === null || $booking->end_at === null) {
            throw new \RuntimeException('The preview debrief booking must have a start and end time.');
        }

        $activatedAt = $team->featureActivatedAt(TeamFeature::Debrief);
        if ($activatedAt === null || $activatedAt->greaterThan($booking->end_at)) {
            $activatedAt = $booking->start_at->copy()->subDay();
        }

        $team->enableFeature(TeamFeature::Debrief, $activatedAt);
        $team->save();

        $climbingManager = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();
        $debrief = BookingDebrief::query()->firstOrCreate(
            ['booking_id' => $booking->getKey()],
            [
                'hours' => 2.0,
                'participant_count' => 8,
                'weather' => WeatherCondition::PartlySunny,
                'notes' => 'Dry conditions. Equipment was checked before use and returned in good condition.',
                'completed_at' => $booking->end_at->copy()->addHour(),
                'completed_by_id' => $climbingManager->getKey(),
            ]
        );
        $debrief->equipmentSets()->sync([
            $climbingSetA->getKey(),
            $climbingRopeA->getKey(),
        ]);
    }

    private function ensureGroup(Team $team, string $label): EquipmentSetGroup
    {
        return EquipmentSetGroup::query()->firstOrCreate(
            [
                'team_id' => $team->getKey(),
                'label' => $label,
            ],
            ['rank' => EquipmentSetGroup::nextRankFor($team)]
        );
    }

    private function ensureEquipmentSet(
        Team $team,
        EquipmentSetGroup $group,
        string $name,
        Activity $activity,
    ): EquipmentSet {
        $equipmentSet = EquipmentSet::query()->updateOrCreate(
            [
                'team_id' => $team->getKey(),
                'name' => $name,
            ],
            ['equipment_set_group_id' => $group->getKey()]
        );
        $equipmentSet->activities()->sync([$activity->getKey()]);

        return $equipmentSet;
    }
}
