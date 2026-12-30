<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\MembershipRole;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;

class PreviewTeamsSeeder extends Seeder
{
    public function run(): void
    {
        $climbingTeam = $this->seedClimbingTeam();
        $wardenTeam = $this->seedWardenTeam();

        $climbingActivity = Activity::query()->where('name', 'Climbing')->firstOrFail();
        $abseilingActivity = Activity::query()->where('name', 'Abseiling')->firstOrFail();
        $climbingAccessActivity = Activity::query()->where('name', 'Climbing Access')->firstOrFail();
        $wardenActivity = Activity::query()->where('name', 'Wardening')->firstOrFail();
        $scoutsAudience = Audience::query()->where('name', 'Scouts')->firstOrFail();
        $teamAudience = Audience::query()->where('name', 'Team')->firstOrFail();
        $foxCovertsVenue = Venue::query()->where('name', 'Fox Coverts Campsite')->firstOrFail();
        $lopcVenue = Venue::query()->where('name', 'Leicester Outdoor Pursuits Centre')->firstOrFail();
        $greenTowersVenue = Venue::query()->where('name', 'Green Towers')->firstOrFail();

        $climbingTeam->addActivity($climbingActivity);
        $climbingTeam->addActivity($abseilingActivity);
        $climbingTeam->addActivity($climbingAccessActivity);
        $climbingTeam->addVenue($foxCovertsVenue);
        $climbingTeam->addVenue($lopcVenue);
        $climbingTeam->addVenue($greenTowersVenue);
        $climbingTeam->setDefaultAudience($climbingActivity, $scoutsAudience);
        $climbingTeam->setDefaultAudience($abseilingActivity, $scoutsAudience);
        $climbingTeam->setDefaultAudience($climbingAccessActivity, $teamAudience);
        $climbingTeam->setDefaultActivity($climbingActivity);
        $climbingTeam->setDefaultVenue($foxCovertsVenue);

        $wardenTeam->addActivity($wardenActivity);
        $wardenTeam->addVenue($foxCovertsVenue);
        $wardenTeam->setDefaultAudience($wardenActivity, $teamAudience);
        $wardenTeam->setDefaultActivity($wardenActivity);
        $wardenTeam->setDefaultVenue($foxCovertsVenue);

        $climbingManager = User::query()->where('email', 'adam.climbs@example.com')->firstOrFail();
        $bobClimbs = User::query()->where('email', 'bob.climbs@example.com')->firstOrFail();
        $erinClimbs = User::query()->where('email', 'erin.climbs@example.com')->firstOrFail();
        $wardenManager = User::query()->where('email', 'charlie.wardens@example.com')->firstOrFail();
        $daveWardens = User::query()->where('email', 'dave.wardens@example.com')->firstOrFail();

        $climbingTeam->grant($climbingManager, MembershipRole::Manager);
        $climbingTeam->grant($bobClimbs, MembershipRole::Member);
        $climbingTeam->grant($daveWardens, MembershipRole::Member);
        $climbingTeam->grant($erinClimbs, MembershipRole::Member);

        $wardenTeam->grant($wardenManager, MembershipRole::Manager);
        $wardenTeam->grant($daveWardens, MembershipRole::Member);
    }

    private function seedClimbingTeam(): Team
    {
        $attributes = [
            'name' => 'Climbing Team',
            'color' => null,
            'mail_from_name' => 'Fox Coverts Climbing Team',
        ];

        $team = Team::query()->firstOrCreate(['slug' => 'climbing'], $attributes);
        $team->update($attributes);

        return $team;
    }

    private function seedWardenTeam(): Team
    {
        $attributes = [
            'name' => 'Warden Team',
            'color' => null,
            'mail_from_name' => 'Fox Coverts Warden Team',
        ];

        $team = Team::query()->firstOrCreate(['slug' => 'warden'], $attributes);
        $team->update($attributes);

        return $team;
    }
}
