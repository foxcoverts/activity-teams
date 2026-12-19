<?php

namespace Tests\Feature\Weather;

use App\Enums\WeatherCondition;
use App\Models\Booking;
use App\Models\Venue;
use App\Services\OpenMeteoWeatherService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenMeteoWeatherServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-06-10 10:00:00', 'Europe/London'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_fetches_hourly_forecast_ignores_outside_hours_and_caches_by_rounded_coords(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'hourly' => [
                    'time' => [
                        '2026-06-11T04:00', // overnight frost — outside booking hours
                        '2026-06-11T10:00',
                        '2026-06-11T11:00',
                        '2026-06-11T12:00',
                        '2026-06-11T22:00',
                        '2026-06-11T23:00',
                        '2026-06-12T00:00',
                        '2026-06-12T01:00',
                    ],
                    'weather_code' => [0, 1, 2, 0, 2, 2, 61, 61],
                    'temperature_2m' => [-4.2, 6.4, 8.6, 10.2, 9.0, 8.0, 7.1, 6.2],
                    'precipitation_probability' => [0, 10, 25, 15, 20, 20, 60, 70],
                ],
            ]),
        ]);

        $venueA = Venue::factory()->create([
            'latitude' => 52.63621,
            'longitude' => -1.13319,
        ]);
        $venueB = Venue::factory()->create([
            'latitude' => 52.63999,
            'longitude' => -1.13111,
        ]);

        $singleDay = Booking::factory()->create([
            'venue_id' => $venueA->id,
            'start_at' => Carbon::parse('2026-06-11 10:00:00', 'Europe/London')->utc(),
            'end_at' => Carbon::parse('2026-06-11 13:00:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);
        $multiDay = Booking::factory()->create([
            'venue_id' => $venueB->id,
            'start_at' => Carbon::parse('2026-06-11 22:00:00', 'Europe/London')->utc(),
            'end_at' => Carbon::parse('2026-06-12 02:00:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);

        $service = app(OpenMeteoWeatherService::class);

        $first = $service->forecastsForBooking($singleDay);
        $second = $service->forecastsForBooking($multiDay);

        $this->assertCount(1, $first);
        $this->assertSame('2026-06-11', $first[0]->date);
        $this->assertSame(WeatherCondition::PartlySunny, $first[0]->condition);
        $this->assertSame(6, $first[0]->minTempC);
        $this->assertSame(10, $first[0]->maxTempC);
        $this->assertSame(25, $first[0]->rainChance);

        $this->assertCount(2, $second);
        $this->assertSame('2026-06-11', $second[0]->date);
        $this->assertSame('2026-06-12', $second[1]->date);
        $this->assertSame(WeatherCondition::LightRain, $second[1]->condition);
        $this->assertSame(70, $second[1]->rainChance);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://api.open-meteo.com/v1/forecast')
                && (float) $request['latitude'] === 52.64
                && (float) $request['longitude'] === -1.13
                && $request['hourly'] === 'weather_code,temperature_2m,precipitation_probability'
                && $request['models'] === 'ukmo_seamless'
                && (int) $request['forecast_days'] === 11
                && $request['timezone'] === 'Europe/London';
        });
    }

    public function test_returns_empty_without_http_call_when_coords_missing_or_out_of_window(): void
    {
        Http::fake();

        $noCoordsVenue = Venue::factory()->create([
            'latitude' => null,
            'longitude' => null,
        ]);
        $coordsVenue = Venue::factory()->create([
            'latitude' => 52.64,
            'longitude' => -1.13,
        ]);

        $noCoordsBooking = Booking::factory()->create([
            'venue_id' => $noCoordsVenue->id,
            'start_at' => Carbon::parse('2026-06-11 10:00:00', 'Europe/London'),
            'end_at' => Carbon::parse('2026-06-11 12:00:00', 'Europe/London'),
        ]);
        $farFutureBooking = Booking::factory()->create([
            'venue_id' => $coordsVenue->id,
            'start_at' => Carbon::parse('2026-06-25 10:00:00', 'Europe/London'),
            'end_at' => Carbon::parse('2026-06-25 12:00:00', 'Europe/London'),
        ]);

        $service = app(OpenMeteoWeatherService::class);

        $this->assertSame([], $service->forecastsForBooking($noCoordsBooking));
        $this->assertSame([], $service->forecastsForBooking($farFutureBooking));

        Http::assertNothingSent();
    }

    public function test_stale_forecast_survives_failed_refreshes_only_until_six_hours_after_fetch(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::sequence()
                ->push(['hourly' => [
                    'time' => ['2026-06-11T10:00'],
                    'weather_code' => [0],
                    'temperature_2m' => [14],
                ]])
                ->pushStatus(500)
                ->push(['hourly' => [
                    'time' => ['2026-06-11T11:00'],
                    'weather_code' => [61],
                    'temperature_2m' => [8],
                ]]),
        ]);
        $booking = Booking::factory()->for(Venue::factory()->state([
            'latitude' => 52.64, 'longitude' => -1.13,
        ]))->create([
            'start_at' => Carbon::parse('2026-06-11 10:00', 'Europe/London')->utc(),
            'end_at' => Carbon::parse('2026-06-11 11:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);
        $service = app(OpenMeteoWeatherService::class);
        $start = now();

        $this->assertSame([], $service->cachedForecastForBooking($booking)?->days);
        Http::assertNothingSent();
        $service->forecastsForBooking($booking);
        $this->travelTo($start->copy()->addMinutes(59));
        $this->assertCount(1, $service->forecastsForBooking($booking));
        Http::assertSentCount(1);

        $this->travelTo($start->copy()->addHour());
        $this->assertSame([], $service->forecastsForBooking($booking));
        $this->assertSame($start->timestamp, $service->cachedForecastForBooking($booking)?->fetchedAt);
        $this->travelTo($start->copy()->addHours(6)->subSecond());
        $this->assertSame([], $service->forecastsForBooking($booking));
        $this->assertSame(14, $service->cachedForecastForBooking($booking)?->days[0]->maxTempC);
        $this->travelTo($start->copy()->addHours(6));
        $this->assertSame([], $service->cachedForecastForBooking($booking)?->days);
        Http::assertSentCount(3);
    }

    public function test_handles_http_errors_and_timeouts_without_caching_failures(): void
    {
        Http::fakeSequence()
            ->pushStatus(500)
            ->pushFailedConnection(new ConnectionException('Timed out'))
            ->push([
                'hourly' => [
                    'time' => ['2026-06-11T10:00', '2026-06-11T11:00'],
                    'weather_code' => [0, 0],
                    'temperature_2m' => [10, 14],
                    'precipitation_probability' => [0, 0],
                ],
            ]);

        $venue = Venue::factory()->create([
            'latitude' => 52.64,
            'longitude' => -1.13,
        ]);
        $booking = Booking::factory()->create([
            'venue_id' => $venue->id,
            'start_at' => Carbon::parse('2026-06-11 10:00:00', 'Europe/London'),
            'end_at' => Carbon::parse('2026-06-11 12:00:00', 'Europe/London'),
            'timezone' => 'Europe/London',
        ]);

        $service = app(OpenMeteoWeatherService::class);

        $this->assertSame([], $service->forecastsForBooking($booking));
        $this->assertSame([], $service->forecastsForBooking($booking));

        $recovered = $service->forecastsForBooking($booking);
        $this->assertCount(1, $recovered);
        $this->assertSame(WeatherCondition::ClearSky, $recovered[0]->condition);
    }
}
