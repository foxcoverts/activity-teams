<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\InviteAttendeesAction;
use App\Actions\RespondToBookingAction;
use App\Enums\BookingAttendeeStatus;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Services\OpenMeteoWeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MobileBookingWeatherTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Date::setTestNow(Date::parse('2026-06-10 10:00:00', 'Europe/London'));
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_attendee_sees_the_cached_forecast_without_a_live_lookup(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'hourly' => [
                    'time' => ['2026-06-12T09:00', '2026-06-12T10:00', '2026-06-12T11:00'],
                    'weather_code' => [2, 61, 2],
                    'temperature_2m' => [6.1, 10.5, 14.9],
                    'precipitation_probability' => [20, 60, 30],
                ],
            ]),
        ]);

        [$member, $booking] = $this->upcomingBooking();
        resolve(OpenMeteoWeatherService::class)->forecastsForBooking($booking);
        Http::assertSentCount(1);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-weather')
            ->assertSee('6–15 °C')
            ->assertSee('Light rain')
            ->assertSee('Open-Meteo.com');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.weather.days.0.temperature', '6–15 °C')
            ->assertJsonPath('booking.weather.days.0.condition_label', 'Light rain')
            ->assertJsonPath('booking.weather.attribution_label', 'Open-Meteo.com');

        Http::assertSentCount(1);
    }

    public function test_weather_is_left_out_when_the_cache_is_empty(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        [$member, $booking] = $this->upcomingBooking();

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertDontSeeHtml('data-mobile-weather')
            ->assertDontSee('Open-Meteo.com');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.weather', null);

        Http::assertNothingSent();
    }

    public function test_weather_is_left_out_when_the_venue_has_no_coords(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        [$member, $booking] = $this->upcomingBooking(coords: false);

        $this->actingAs($member);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.weather', null);

        Http::assertNothingSent();
    }

    public function test_member_timeline_hides_invites_and_shows_attendance_as_the_member_feed(): void
    {
        $manager = User::factory()->teamManager()->create(['name' => 'Manager']);
        $team = $manager->managedTeams()->firstOrFail();
        $member = User::factory()->teamMember($team)->create(['name' => 'Casey']);
        $onlooker = User::factory()->teamMember($team)->create(['name' => 'Onlooker']);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();

        $this->actingAs($manager);
        resolve(InviteAttendeesAction::class)($booking, [$member->id, $onlooker->id], $manager);
        (new RespondToBookingAction($booking, $member))($member, BookingAttendeeStatus::Accepted);

        $this->actingAs($onlooker);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-timeline')
            ->assertDontSeeHtml('data-mobile-timeline open')
            ->assertSee(__('Recent activity'))
            ->assertDontSee('invited')
            ->assertDontSeeHtml('/members/');

        $html = $this->timelineHtml($booking);

        $this->assertStringNotContainsString('invited', $html);
        $this->assertStringContainsString('Casey', $html);
        $this->assertStringContainsString('can help', $html);
    }

    public function test_lead_notes_changes_are_hidden_from_a_member_and_shown_to_the_lead_and_manager(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $lead = User::factory()->teamMember($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'lead_instructor_id' => $lead->getKey(),
            'requires_lead_instructor' => true,
            'lead_instructor_notes' => null,
        ]);
        foreach ([$lead, $member] as $attendee) {
            $booking->attendees()->attach($attendee->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        }
        $booking->lead_instructor_notes = 'Bring helmets';
        $booking->save();

        $this->actingAs($member);
        $this->assertStringNotContainsString('lead instructor notes', $this->timelineHtml($booking));

        $this->actingAs($lead);
        $this->assertStringContainsString('lead instructor notes', $this->timelineHtml($booking));

        $this->actingAs($manager);
        $this->assertStringContainsString('lead instructor notes', $this->timelineHtml($booking));
    }

    public function test_a_guest_attendee_sees_weather_and_the_member_timeline(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'hourly' => [
                    'time' => ['2026-06-12T09:00'],
                    'weather_code' => [0],
                    'temperature_2m' => [15],
                    'precipitation_probability' => [0],
                ],
            ]),
        ]);

        $team = Team::factory()->create();
        $guest = User::factory()->create();
        $venue = Venue::factory()->create([
            'latitude' => 52.6362,
            'longitude' => -1.1332,
        ]);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'venue_id' => $venue->id,
            'start_at' => Date::parse('2026-06-12 09:00', 'Europe/London')->utc(),
            'end_at' => Date::parse('2026-06-12 12:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);
        $booking->attendees()->attach($guest->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        resolve(OpenMeteoWeatherService::class)->forecastsForBooking($booking);

        $this->actingAs($guest);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.weather.days.0.temperature', '15 °C')
            ->assertJsonPath('booking.timeline.summary', fn (mixed $summary): bool => is_string($summary) && str_starts_with($summary, 'Recent activity'));
    }

    public function test_a_suspended_member_cannot_read_weather_or_the_timeline(): void
    {
        $team = Team::factory()->create();
        $suspended = User::factory()->teamMember($team)->suspended()->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($suspended->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($suspended);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Booking}
     */
    private function upcomingBooking(bool $coords = true): array
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $venue = Venue::factory()->create([
            'latitude' => $coords ? 52.6362 : null,
            'longitude' => $coords ? -1.1332 : null,
        ]);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'venue_id' => $venue->id,
            'start_at' => Date::parse('2026-06-12 09:00', 'Europe/London')->utc(),
            'end_at' => Date::parse('2026-06-12 12:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        return [$member, $booking];
    }

    private function timelineHtml(Booking $booking): string
    {
        $items = $this->getJson(route('mobile.data.booking', $booking))->json('booking.timeline.items');
        $this->assertIsArray($items);

        return collect($items)
            ->pluck('html')
            ->implode(' ');
    }
}
