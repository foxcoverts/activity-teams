<?php

namespace Tests\Feature\Weather;

use App\Enums\MembershipRole;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class BookingWeatherInfolistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-06-10 10:00:00', 'Europe/London'));
        Filament::setCurrentPanel('teams');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_renders_weather_summary_and_open_meteo_attribution_for_upcoming_booking(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'hourly' => [
                    'time' => ['2026-06-12T04:00', '2026-06-12T09:00', '2026-06-12T10:00', '2026-06-12T11:00'],
                    'weather_code' => [0, 2, 61, 2],
                    'temperature_2m' => [-4.0, 6.1, 10.5, 14.9],
                    'precipitation_probability' => [0, 20, 60, 30],
                ],
            ]),
        ]);

        $team = Team::factory()->create();
        $member = User::factory()->create();
        $team->grant($member, MembershipRole::Member);
        $venue = Venue::factory()->create([
            'latitude' => 52.6362,
            'longitude' => -1.1332,
        ]);
        $booking = Booking::factory()->confirmed()->forTeam($team)->create([
            'venue_id' => $venue->getKey(),
            'start_at' => Carbon::parse('2026-06-12 09:00:00', 'Europe/London')->utc(),
            'end_at' => Carbon::parse('2026-06-12 12:00:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);

        $this->actingAs($member);
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertSee('Light rain · 6–15 °C · 60% rain')
            ->assertSee('Open-Meteo.com')
            ->assertSeeHtml('https://open-meteo.com/');
    }

    public function test_renders_per_day_lines_for_multi_day_booking(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'hourly' => [
                    'time' => ['2026-06-12T22:00', '2026-06-12T23:00', '2026-06-13T00:00', '2026-06-13T01:00'],
                    'weather_code' => [2, 2, 0, 0],
                    'temperature_2m' => [7, 16, 9, 20],
                    'precipitation_probability' => [20, 15, 5, 5],
                ],
            ]),
        ]);

        $team = Team::factory()->create();
        $member = User::factory()->create();
        $team->grant($member, MembershipRole::Member);
        $venue = Venue::factory()->create([
            'latitude' => 52.6362,
            'longitude' => -1.1332,
        ]);
        $booking = Booking::factory()->confirmed()->forTeam($team)->create([
            'venue_id' => $venue->getKey(),
            'start_at' => Carbon::parse('2026-06-12 22:00:00', 'Europe/London')->utc(),
            'end_at' => Carbon::parse('2026-06-13 02:00:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);

        $this->actingAs($member);
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertSee('Fri 12 Jun: Partly sunny · 7–16 °C · 20% rain')
            ->assertSee('Sat 13 Jun: Clear sky · 9–20 °C · 5% rain')
            ->assertSee('Open-Meteo.com');
    }

    public function test_hides_weather_and_attribution_when_venue_has_no_coords(): void
    {
        Http::fake();

        $team = Team::factory()->create();
        $member = User::factory()->create();
        $team->grant($member, MembershipRole::Member);
        $venue = Venue::factory()->create([
            'latitude' => null,
            'longitude' => null,
        ]);
        $booking = Booking::factory()->confirmed()->forTeam($team)->create([
            'venue_id' => $venue->getKey(),
            'start_at' => Carbon::parse('2026-06-12 09:00:00', 'Europe/London'),
            'end_at' => Carbon::parse('2026-06-12 15:00:00', 'Europe/London'),
            'timezone' => 'Europe/London',
        ]);

        $this->actingAs($member);
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertDontSee('Open-Meteo.com');

        Http::assertNothingSent();
    }
}
