<?php

namespace Tests\Feature;

use App\Filament\Member\Resources\Bookings\BookingResource as MemberBookingResource;
use App\Filament\Teams\Resources\Bookings\BookingResource as TeamsBookingResource;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\User;
use App\Models\Venue;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingGlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_teams_global_search_matches_bookings_by_activity_label_without_querying_display_name(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()->withAudience($audience)->create(['name' => 'Wall']);
        $venue = Venue::factory()->create(['name' => 'Fox Coverts Campsite']);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'activity_label' => 'Climbing',
            'audience_id' => $audience->getKey(),
            'group_name' => '1st Anytown Scouts',
            'venue_id' => $venue->getKey(),
            'start_at' => '2026-10-24 10:30:00',
            'end_at' => '2026-10-24 12:30:00',
            'timezone' => 'Europe/London',
        ]);

        $this->actingAs($manager);

        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = TeamsBookingResource::getGlobalSearchResults('climbing');

        $this->assertCount(1, $results);
        $this->assertSame($booking->display_name, $results->first()->title);
        $this->assertCount(2, $results->first()->details);
        $this->assertStringContainsString(
            'Sat 24 Oct 2026, 11:30 to 13:30 (2 hours)',
            (string) $results->first()->details[0],
        );
        $this->assertStringContainsString('Fox Coverts Campsite', (string) $results->first()->details[1]);
        $this->assertSame(
            TeamsBookingResource::getUrl('view', ['record' => $booking]),
            $results->first()->url,
        );
    }

    public function test_teams_global_search_matches_bookings_by_group_name(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()->withAudience($audience)->create();
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'activity_label' => 'Climbing',
            'audience_id' => $audience->getKey(),
            'group_name' => '1st Anytown Scouts',
        ]);

        $this->actingAs($manager);

        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = TeamsBookingResource::getGlobalSearchResults('Anytown');

        $this->assertCount(1, $results);
        $this->assertSame('Climbing · 1st Anytown Scouts', $results->first()->title);
    }

    public function test_member_global_search_matches_bookings_by_audience_name(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $audience = Audience::factory()->create(['name' => 'Explorers']);
        $activity = Activity::factory()->withAudience($audience)->create();
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'activity_label' => 'Climbing',
            'audience_id' => $audience->getKey(),
            'group_name' => null,
        ]);

        $this->actingAs($member);

        Filament::setCurrentPanel('member');

        $results = MemberBookingResource::getGlobalSearchResults('Explorers');

        $this->assertCount(1, $results);
        $this->assertSame('Climbing · Explorers', $results->first()->title);
        $this->assertStringContainsString($team->name, (string) $results->first()->details[2]);
    }

    public function test_booking_search_lists_upcoming_before_past_and_soonest_first(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()->withAudience($audience)->create();

        $this->travelTo('2026-12-07 12:00:00');

        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->getKey(),
            'group_name' => 'Past far',
            'start_at' => '2024-04-02 08:00:00',
            'end_at' => '2024-04-02 14:00:00',
            'timezone' => 'UTC',
        ]);
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->getKey(),
            'group_name' => 'Past recent',
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 15:00:00',
            'timezone' => 'UTC',
        ]);
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->getKey(),
            'group_name' => 'Later upcoming',
            'start_at' => '2026-12-20 09:00:00',
            'end_at' => '2026-12-20 15:00:00',
            'timezone' => 'UTC',
        ]);
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->getKey(),
            'group_name' => 'This weekend',
            'start_at' => '2026-12-13 09:00:00',
            'end_at' => '2026-12-13 15:00:00',
            'timezone' => 'UTC',
        ]);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = TeamsBookingResource::getGlobalSearchResults('Maintenance');

        $this->assertSame([
            'Maintenance · This weekend',
            'Maintenance · Later upcoming',
            'Maintenance · Past recent',
            'Maintenance · Past far',
        ], $results->map(fn ($result): string => (string) $result->title)->all());
    }
}
