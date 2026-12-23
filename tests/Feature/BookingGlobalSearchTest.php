<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Resources\Bookings\BookingResource as MemberBookingResource;
use App\Filament\Teams\Resources\Bookings\BookingResource as TeamsBookingResource;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\User;
use App\Models\Venue;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BookingGlobalSearchTest extends TestCase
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
            'activity_id' => $activity->id,
            'activity_label' => 'Climbing',
            'audience_id' => $audience->id,
            'group_name' => '1st Anytown Scouts',
            'venue_id' => $venue->id,
            'start_at' => '2026-10-24 10:30:00',
            'end_at' => '2026-10-24 12:30:00',
            'timezone' => 'Europe/London',
        ]);

        $this->actingAs($manager);

        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = $this->searchResults(TeamsBookingResource::class, 'climbing');

        $this->assertCount(1, $results);
        $this->assertSame($booking->display_name, $results[0]->title);
        $this->assertCount(2, $results[0]->details);
        $this->assertStringContainsString(
            'Sat 24 Oct 2026, 11:30 to 13:30 (2 hours)',
            $this->searchDetails($results[0])[0],
        );
        $this->assertStringContainsString('Fox Coverts Campsite', $this->searchDetails($results[0])[1]);
        $this->assertSame(
            TeamsBookingResource::getUrl('view', ['record' => $booking]),
            $results[0]->url,
        );
    }

    public function test_teams_global_search_matches_bookings_by_group_name(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()->withAudience($audience)->create();
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->id,
            'activity_label' => 'Climbing',
            'audience_id' => $audience->id,
            'group_name' => '1st Anytown Scouts',
        ]);

        $this->actingAs($manager);

        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = $this->searchResults(TeamsBookingResource::class, 'Anytown');

        $this->assertCount(1, $results);
        $this->assertSame('Climbing · 1st Anytown Scouts', $results[0]->title);
    }

    public function test_member_global_search_matches_bookings_by_audience_name(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $audience = Audience::factory()->create(['name' => 'Explorers']);
        $activity = Activity::factory()->withAudience($audience)->create();
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->id,
            'activity_label' => 'Climbing',
            'audience_id' => $audience->id,
            'group_name' => null,
        ]);

        $this->actingAs($member);

        Filament::setCurrentPanel('member');

        $results = $this->searchResults(MemberBookingResource::class, 'Explorers');

        $this->assertCount(1, $results);
        $this->assertSame('Climbing · Explorers', $results[0]->title);
        $this->assertStringContainsString($team->name, $this->searchDetails($results[0])[2]);
    }

    public function test_booking_search_lists_upcoming_before_past_and_soonest_first(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $audience = Audience::factory()->create(['name' => 'Scouts']);
        $activity = Activity::factory()->withAudience($audience)->create();

        $this->travelTo('2026-12-07 12:00:00');

        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->id,
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->id,
            'group_name' => 'Past far',
            'start_at' => '2024-04-02 08:00:00',
            'end_at' => '2024-04-02 14:00:00',
            'timezone' => 'UTC',
        ]);
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->id,
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->id,
            'group_name' => 'Past recent',
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 15:00:00',
            'timezone' => 'UTC',
        ]);
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->id,
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->id,
            'group_name' => 'Later upcoming',
            'start_at' => '2026-12-20 09:00:00',
            'end_at' => '2026-12-20 15:00:00',
            'timezone' => 'UTC',
        ]);
        Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->id,
            'activity_label' => 'Maintenance',
            'audience_id' => $audience->id,
            'group_name' => 'This weekend',
            'start_at' => '2026-12-13 09:00:00',
            'end_at' => '2026-12-13 15:00:00',
            'timezone' => 'UTC',
        ]);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = $this->searchResults(TeamsBookingResource::class, 'Maintenance');

        $this->assertSame([
            'Maintenance · This weekend',
            'Maintenance · Later upcoming',
            'Maintenance · Past recent',
            'Maintenance · Past far',
        ], array_map(fn (GlobalSearchResult $result): string => $this->renderedText($result->title), $results));
    }
}
