<?php

declare(strict_types=1);

namespace Tests\Feature\Weather;

use App\Enums\WeatherCondition;
use App\Filament\Support\Forms\EnumSelect;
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
use Livewire\Livewire;
use Tests\TestCase;

final class DebriefWeatherSuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Date::setTestNow(Date::parse('2026-06-15 10:00:00', 'Europe/London'));
        Filament::setCurrentPanel('teams');
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_condition_for_booking_uses_archive_for_past_sessions(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'hourly' => [
                    'time' => [],
                    'weather_code' => [],
                    'temperature_2m' => [],
                    'precipitation_probability' => [],
                ],
            ]),
            'https://archive-api.open-meteo.com/v1/archive*' => Http::response([
                'hourly' => [
                    'time' => [
                        '2026-06-01T10:00',
                        '2026-06-01T11:00',
                        '2026-06-01T12:00',
                    ],
                    'weather_code' => [61, 63, 3],
                    'temperature_2m' => [8.0, 9.0, 10.0],
                ],
            ]),
        ]);

        $venue = Venue::factory()->create([
            'latitude' => 52.64,
            'longitude' => -1.13,
        ]);
        $booking = Booking::factory()->create([
            'venue_id' => $venue->id,
            'start_at' => Date::parse('2026-06-01 10:00:00', 'Europe/London')->utc(),
            'end_at' => Date::parse('2026-06-01 13:00:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);

        $condition = resolve(OpenMeteoWeatherService::class)->conditionForBooking($booking);

        $this->assertSame(WeatherCondition::Rain, $condition);
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://archive-api.open-meteo.com/v1/archive'));
    }

    public function test_condition_for_booking_soft_fails_when_archive_empty(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response(['hourly' => ['time' => []]], 200),
            'https://archive-api.open-meteo.com/v1/archive*' => Http::response(['hourly' => ['time' => []]], 200),
        ]);

        $venue = Venue::factory()->create([
            'latitude' => 52.64,
            'longitude' => -1.13,
        ]);
        $booking = Booking::factory()->create([
            'venue_id' => $venue->id,
            'start_at' => Date::parse('2026-06-01 10:00:00', 'Europe/London')->utc(),
            'end_at' => Date::parse('2026-06-01 12:00:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);

        $this->assertNull(resolve(OpenMeteoWeatherService::class)->conditionForBooking($booking));
    }

    public function test_an_empty_weather_lookup_clears_the_hint_and_keeps_the_empty_placeholder(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response(['hourly' => ['time' => []]]),
            'https://archive-api.open-meteo.com/v1/archive*' => Http::response(['hourly' => ['time' => []]]),
        ]);
        [$lead, $booking] = $this->debriefablePastBooking();
        $this->actingAs($lead);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->mountAction('completeDebrief')
            ->assertMountedActionModalSee(['No weather', 'Looking up weather…'])
            ->call('suggestCompleteDebriefWeather')
            ->assertSet('mountedActions.0.data.weather', null)
            ->assertMountedActionModalDontSee('Looking up weather…')
            ->assertMountedActionModalSee('No weather');
    }

    public function test_suggest_complete_debrief_weather_fills_when_untouched(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response(['hourly' => ['time' => []]], 200),
            'https://archive-api.open-meteo.com/v1/archive*' => Http::response([
                'hourly' => [
                    'time' => ['2026-06-01T10:00', '2026-06-01T11:00'],
                    'weather_code' => [0, 0],
                    'temperature_2m' => [12.0, 13.0],
                ],
            ]),
        ]);

        [$lead, $booking] = $this->debriefablePastBooking();

        $this->actingAs($lead);
        Filament::setTenant($booking->team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->mountAction('completeDebrief')
            ->assertSchemaComponentExists('weather', checkComponentUsing: fn (EnumSelect $field): bool => ! $field->hasDynamicOptions()
                && str_contains($this->optionLabel($field->getOptions(), WeatherCondition::ClearSky->value), '<svg'))
            ->assertSet('mountedActions.0.data.weather', null)
            ->assertSet('mountedActions.0.data.weather_loading', true)
            ->call('suggestCompleteDebriefWeather')
            ->assertSet('mountedActions.0.data.weather', WeatherCondition::ClearSky->value)
            ->assertSet('mountedActions.0.data.weather_loading', false);
    }

    public function test_suggest_complete_debrief_weather_does_not_overwrite_user_choice(): void
    {
        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response(['hourly' => ['time' => []]], 200),
            'https://archive-api.open-meteo.com/v1/archive*' => Http::response([
                'hourly' => [
                    'time' => ['2026-06-01T10:00', '2026-06-01T11:00'],
                    'weather_code' => [0, 0],
                    'temperature_2m' => [12.0, 13.0],
                ],
            ]),
        ]);

        [$lead, $booking] = $this->debriefablePastBooking();

        $this->actingAs($lead);
        Filament::setTenant($booking->team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->mountAction('completeDebrief')
            ->set('mountedActions.0.data.weather', WeatherCondition::Rain->value)
            ->set('mountedActions.0.data.weather_touched', true)
            ->call('suggestCompleteDebriefWeather')
            ->assertSet('mountedActions.0.data.weather', WeatherCondition::Rain->value)
            ->assertSet('mountedActions.0.data.weather_loading', false);
    }

    /**
     * @return array{0: User, 1: Booking}
     */
    private function debriefablePastBooking(): array
    {
        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $venue = Venue::factory()->create([
            'latitude' => 52.64,
            'longitude' => -1.13,
        ]);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'venue_id' => $venue->id,
            'lead_instructor_id' => $lead->id,
            'start_at' => Date::parse('2026-06-01 10:00:00', 'Europe/London')->utc(),
            'end_at' => Date::parse('2026-06-01 12:00:00', 'Europe/London')->utc(),
            'timezone' => 'Europe/London',
        ]);

        return [$lead, $booking];
    }
}
