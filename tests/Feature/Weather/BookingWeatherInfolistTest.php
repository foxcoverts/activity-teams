<?php

declare(strict_types=1);

namespace Tests\Feature\Weather;

use App\Enums\MembershipRole;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Services\OpenMeteoWeatherService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

final class BookingWeatherInfolistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Date::setTestNow(Date::parse('2026-06-10 10:00:00', 'Europe/London'));
        Filament::setCurrentPanel('teams');
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_defers_the_lookup_and_replaces_the_booking_details_with_weather_and_attribution(): void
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

        $booking = $this->upcomingBooking();

        $page = Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertSeeHtml('x-data="bookingWeather"')
            ->assertSeeHtml('data-weather-fresh-until="0"')
            ->assertSee('Looking up weather…')
            ->assertDontSee('Open-Meteo.com');
        Http::assertNothingSent();

        $this->assertRefreshedDetails($page, ['Light rain · 6–15 °C · 60% rain', 'https://open-meteo.com/']);
        $page->assertJsonPath('components.0.snapshot', fn (string $snapshot): bool => in_array(
            'refreshBookingWeather',
            json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['memo']['async'] ?? [],
            true,
        ));
        Http::assertSentCount(1);
    }

    public function test_a_return_uses_a_newer_shared_forecast_and_drops_it_after_the_session(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::sequence()
                ->push(['hourly' => ['time' => ['2026-06-12T09:00'], 'weather_code' => [0], 'temperature_2m' => [15]]])
                ->push(['hourly' => ['time' => ['2026-06-12T09:00'], 'weather_code' => [61], 'temperature_2m' => [10]]]),
        ]);
        $booking = $this->upcomingBooking();
        $service = resolve(OpenMeteoWeatherService::class);
        $service->forecastsForBooking($booking);
        $this->travel(61)->minutes();

        $page = Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertSee('Clear sky · 15 °C')
            ->assertSee('Open-Meteo.com');
        Http::assertSentCount(1);

        $service->forecastsForBooking($booking);
        $this->assertRefreshedDetails($page, ['Light rain · 10 °C', 'Open-Meteo.com'], ['Clear sky']);
        $this->travelTo($booking->end_at->copy()->addMinute());
        $this->assertRefreshedDetails($page, [], ['bookingWeather', 'Open-Meteo.com', 'Light rain', 'Looking up weather…']);
        Http::assertSentCount(2);
    }

    public function test_renders_cached_per_day_lines_for_multi_day_booking_immediately(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::sequence()->push([
                'hourly' => [
                    'time' => ['2026-06-12T22:00', '2026-06-12T23:00', '2026-06-13T00:00', '2026-06-13T01:00'],
                    'weather_code' => [2, 2, 0, 0],
                    'temperature_2m' => [7, 16, 9, 20],
                    'precipitation_probability' => [20, 15, 5, 5],
                ],
            ])->pushStatus(503),
        ]);

        $booking = $this->upcomingBooking('2026-06-12 22:00', '2026-06-13 02:00');
        resolve(OpenMeteoWeatherService::class)->forecastsForBooking($booking);

        $forecast = [
            'Fri 12 Jun: Partly sunny · 7–16 °C · 20% rain',
            'Sat 13 Jun: Clear sky · 9–20 °C · 5% rain',
            'Open-Meteo.com',
        ];
        $page = Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertSee($forecast)
            ->assertSeeHtml('data-weather-fresh-until="'.now()->addHour()->timestamp.'"');
        Http::assertSentCount(1);

        $this->travel(70)->minutes();
        $this->assertRefreshedDetails($page, $forecast);
        Http::assertSentCount(2);
    }

    public function test_hides_weather_and_attribution_when_venue_has_no_coords(): void
    {
        Http::fake();
        $booking = $this->upcomingBooking(coords: false);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertDontSeeHtml('x-data="bookingWeather"')
            ->assertDontSee('Open-Meteo.com');

        Http::assertNothingSent();
    }

    private function upcomingBooking(string $start = '2026-06-12 09:00', string $end = '2026-06-12 12:00', bool $coords = true): Booking
    {
        $team = Team::factory()->create();
        $member = User::factory()->create();
        $team->grant($member, MembershipRole::Member);
        $venue = Venue::factory()->create([
            'latitude' => $coords ? 52.6362 : null,
            'longitude' => $coords ? -1.1332 : null,
        ]);
        $booking = Booking::factory()->confirmed()->forTeam($team)->create([
            'venue_id' => $venue->id,
            'start_at' => Date::parse($start, 'Europe/London')->utc(),
            'end_at' => Date::parse($end, 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);

        $this->actingAs($member);
        Filament::setTenant($team);

        return $booking;
    }

    /**
     * @param  Testable<ViewBooking>  $page
     * @param  list<string>  $expected
     * @param  list<string>  $absent
     */
    private function assertRefreshedDetails(Testable $page, array $expected, array $absent = []): void
    {
        $page->call('refreshBookingWeather')
            ->assertJsonMissingPath('components.0.effects.html')
            ->assertJsonPath('components.0.effects.partials', function (array $partials) use ($expected, $absent): bool {
                $details = $partials['schema-component::infolist.booking-details'];
                foreach ($expected as $text) {
                    $this->assertStringContainsString($text, $details);
                }
                foreach ($absent as $text) {
                    $this->assertStringNotContainsString($text, $details);
                }

                return true;
            });
    }
}
