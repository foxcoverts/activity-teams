<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityAudience;
use App\Models\Audience;
use App\Models\Lock;
use App\Models\Venue;
use Illuminate\Database\Seeder;

class PreviewCatalogSeeder extends Seeder
{
    private const array REQUIRES_SCOUT_CLIMBING_PERMIT = ['kind' => 'scout_permit', 'criteria' => ['activity' => 'Climbing and Abseiling', 'permit_type' => 'leadership']];

    private const array REQUIRES_GIRLGUIDING_CLIMBING = ['kind' => 'girlguiding', 'criteria' => ['scheme' => 'Climbing']];

    private const array REQUIRES_CWI = ['kind' => 'mountain_training', 'criteria' => ['award' => 'Climbing Wall Instructor']];

    private const array REQUIRES_CWI_ABSEIL = ['kind' => 'mountain_training', 'criteria' => ['award' => 'Climbing Wall Instructor (Abseil)']];

    public function run(): void
    {
        $audiences = $this->seedAudiences();

        $climbingActivity = $this->seedClimbingActivity($audiences);
        $abseilingActivity = $this->seedAbseilingActivity($audiences);
        $climbingAccessActivity = $this->seedClimbingAccessActivity($audiences['team']);
        $wardenActivity = $this->seedWardenActivity($audiences['team']);

        $foxCovertsVenue = $this->seedFoxCovertsVenue();
        $this->seedLOPCVenue();
        $this->seedGreenTowersVenue();

        $campsiteClimbingLock = $this->seedLock('Campsite Climbing', $foxCovertsVenue, [
            $climbingActivity,
            $abseilingActivity,
            $climbingAccessActivity,
        ]);
        $this->seedLock('Campsite Warden', $foxCovertsVenue, [$wardenActivity], [$campsiteClimbingLock]);
    }

    /**
     * @return array<string, Audience>
     */
    private function seedAudiences(): array
    {
        return [
            'scouts' => Audience::query()->firstOrCreate(['name' => 'Scouts']),
            'girlguides' => Audience::query()->firstOrCreate(['name' => 'Girlguides']),
            'public' => Audience::query()->firstOrCreate(['name' => 'Public']),
            'team' => Audience::query()->firstOrCreate(['name' => 'Team']),
        ];
    }

    /**
     * @param  array<string, Audience>  $audiences
     */
    private function seedAbseilingActivity(array $audiences): Activity
    {
        $activity = Activity::query()->firstOrCreate(['name' => 'Abseiling']);
        $this->ensureActivityAudience($activity, $audiences['scouts'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI_ABSEIL]
        );
        $this->ensureActivityAudience($activity, $audiences['girlguides'],
            [self::REQUIRES_GIRLGUIDING_CLIMBING, self::REQUIRES_CWI_ABSEIL],
            [self::REQUIRES_CWI_ABSEIL]
        );
        $this->ensureActivityAudience($activity, $audiences['public'],
            [self::REQUIRES_CWI_ABSEIL]
        );
        $this->ensureActivityAudience($activity, $audiences['team'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI_ABSEIL]
        );

        return $activity;
    }

    /**
     * @param  array<string, Audience>  $audiences
     */
    private function seedClimbingActivity(array $audiences): Activity
    {
        $activity = Activity::query()->firstOrCreate(['name' => 'Climbing']);
        $this->ensureActivityAudience($activity, $audiences['scouts'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI]
        );
        $this->ensureActivityAudience($activity, $audiences['girlguides'],
            [self::REQUIRES_GIRLGUIDING_CLIMBING, self::REQUIRES_CWI],
            [self::REQUIRES_CWI]
        );
        $this->ensureActivityAudience($activity, $audiences['public'],
            [self::REQUIRES_CWI]
        );
        $this->ensureActivityAudience($activity, $audiences['team'],
            [self::REQUIRES_SCOUT_CLIMBING_PERMIT],
            [self::REQUIRES_CWI]
        );

        return $activity;
    }

    private function seedClimbingAccessActivity(Audience $teamAudience): Activity
    {
        $activity = Activity::query()->updateOrCreate(
            ['name' => 'Climbing Access'],
            ['description' => 'Tower access only - e.g., inspection', 'requires_activity_label' => true]
        );
        $this->ensureActivityAudience($activity, $teamAudience);

        return $activity;
    }

    private function seedWardenActivity(Audience $teamAudience): Activity
    {
        $activity = Activity::query()->firstOrCreate(['name' => 'Wardening']);
        $this->ensureActivityAudience($activity, $teamAudience);

        return $activity;
    }

    private function seedFoxCovertsVenue(): Venue
    {
        return Venue::query()->updateOrCreate(
            ['name' => 'Fox Coverts Campsite'],
            [
                'street' => 'Newbold Road',
                'city' => 'Kirkby Mallory',
                'postcode' => 'LE9 7QG',
                'country' => 'GB',
                'latitude' => '52.6116754',
                'longitude' => '-1.3357186',
                'requires_centre_qualifications' => false,
            ]
        );
    }

    private function seedLOPCVenue(): Venue
    {
        return Venue::query()->updateOrCreate(
            ['name' => 'Leicester Outdoor Pursuits Centre'],
            [
                'notes' => 'LOPC',
                'street' => 'Loughborough Rd',
                'city' => 'Leicester',
                'postcode' => 'LE4 5PN',
                'country' => 'GB',
                'latitude' => '52.6634794',
                'longitude' => '-1.1268926',
                'requires_centre_qualifications' => false,
            ]
        );
    }

    private function seedGreenTowersVenue(): Venue
    {
        return Venue::query()->updateOrCreate(
            ['name' => 'Green Towers'],
            [
                'notes' => 'Green Towers Hinckley Club for Young People (HC4YP)',
                'street' => 'Richmond Park',
                'street2' => 'Richmond Road',
                'city' => 'Hinckley',
                'postcode' => 'LE10 0DZ',
                'country' => 'GB',
                'latitude' => '52.552557446946',
                'longitude' => '-1.3772392272949',
                'requires_centre_qualifications' => true,
            ]
        );
    }

    /**
     * @param  Activity[]  $activities
     * @param  Lock[]  $covers
     */
    private function seedLock(string $name, Venue $venue, array $activities, array $covers = []): Lock
    {
        $lock = Lock::query()->firstOrCreate(['name' => $name]);

        foreach ($activities as $activity) {
            $this->ensureLockRequiredFor($lock, $activity, $venue);
        }

        $lock->covers()->syncWithoutDetaching($covers);

        return $lock;
    }

    /**
     * @param  array<int, array<string, array<string, string>|string>>  $qualificationRequirements
     * @param  array<int, array<string, array<string, string>|string>>  $centreRequirements
     */
    private function ensureActivityAudience(
        Activity $activity,
        Audience $audience,
        array $qualificationRequirements = [],
        array $centreRequirements = [],
    ): void {
        $pairing = ActivityAudience::query()->firstOrCreate(
            ['activity_id' => $activity->id, 'audience_id' => $audience->id]
        );
        $pairing->qualificationRequirements()->delete();
        foreach ($qualificationRequirements as $qualificationRequirement) {
            $pairing->qualificationRequirements()->create($qualificationRequirement);
        }
        $pairing->centreRequirements()->delete();
        if ($centreRequirements !== []) {
            $centre = $pairing->centreRequirements()->create([]);
            foreach ($centreRequirements as $centreRequirement) {
                $centre->qualificationRequirements()->create([
                    ...$centreRequirement,
                    'activity_audience_id' => $pairing->id,
                ]);
            }
        }
    }

    private function ensureLockRequiredFor(Lock $lock, Activity $activity, Venue $venue): void
    {
        $lock->requirements()->firstOrCreate([
            'activity_id' => $activity->id,
            'venue_id' => $venue->id,
        ]);
    }
}
