<?php

namespace App\Services;

use App\Enums\WeatherCondition;
use App\Models\Booking;
use App\Support\Coords;
use App\Support\Weather\DailyForecast;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class OpenMeteoWeatherService
{
    private const string FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';

    private const int FORECAST_DAYS = 11;

    private const int CACHE_TTL_MINUTES = 60;

    private const int REQUEST_TIMEOUT_SECONDS = 3;

    /**
     * @return list<DailyForecast>
     */
    public function forecastsForBooking(Booking $booking): array
    {
        $coords = $booking->coords;

        if (! $coords instanceof Coords || $booking->start_at === null) {
            return [];
        }

        $timezone = $this->resolveTimezone($booking->timezone);
        $hoursByDate = DailyForecast::eligibleHoursByDate($booking->start_at, $booking->end_at, now(), $timezone);

        if ($hoursByDate === []) {
            return [];
        }

        return $this->forecastsForCoords($coords, $hoursByDate, $timezone);
    }

    /**
     * @param  array<string, list<string>>  $hoursByDate
     * @return list<DailyForecast>
     */
    public function forecastsForCoords(Coords $coords, array $hoursByDate, string $timezone = 'Europe/London'): array
    {
        if ($hoursByDate === []) {
            return [];
        }

        $roundedLat = round($coords->latitude, 2);
        $roundedLng = round($coords->longitude, 2);
        $cacheKey = sprintf('weather:hourly:%.2f:%.2f:%s', $roundedLat, $roundedLng, $timezone);

        /** @var array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>|null $cached */
        $cached = Cache::get($cacheKey);

        if (! is_array($cached)) {
            $cached = $this->fetchHourlyMap($roundedLat, $roundedLng, $timezone);

            if ($cached === null) {
                return [];
            }

            Cache::put($cacheKey, $cached, now()->addMinutes(self::CACHE_TTL_MINUTES));
        }

        $forecasts = [];

        foreach ($hoursByDate as $date => $hours) {
            $temps = [];
            $rainChances = [];
            $worstCondition = null;

            foreach ($hours as $hourKey) {
                if (! isset($cached[$hourKey])) {
                    continue;
                }

                $slot = $cached[$hourKey];
                $temps[] = $slot['temp_c'];

                if ($slot['rain_chance'] !== null) {
                    $rainChances[] = $slot['rain_chance'];
                }

                $condition = WeatherCondition::fromWmoCode($slot['weather_code']);

                if ($worstCondition === null || $condition->severity() > $worstCondition->severity()) {
                    $worstCondition = $condition;
                }
            }

            if ($temps === [] || $worstCondition === null) {
                continue;
            }

            $forecasts[] = new DailyForecast(
                date: $date,
                condition: $worstCondition,
                minTempC: (int) round(min($temps)),
                maxTempC: (int) round(max($temps)),
                rainChance: $rainChances !== [] ? max($rainChances) : null,
            );
        }

        return $forecasts;
    }

    /**
     * @return array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>|null
     */
    private function fetchHourlyMap(float $latitude, float $longitude, string $timezone): ?array
    {
        try {
            $response = Http::timeout(self::REQUEST_TIMEOUT_SECONDS)->get(self::FORECAST_URL, [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'hourly' => 'weather_code,temperature_2m,precipitation_probability',
                'models' => 'ukmo_seamless',
                'timezone' => $timezone,
                'forecast_days' => self::FORECAST_DAYS,
            ]);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $hourly = $response->json('hourly');

        if (! is_array($hourly) || empty($hourly['time']) || ! is_array($hourly['time'])) {
            return null;
        }

        $byHour = [];

        foreach ($hourly['time'] as $index => $hour) {
            if (
                ! is_string($hour)
                || ! isset($hourly['weather_code'][$index], $hourly['temperature_2m'][$index])
            ) {
                continue;
            }

            $rainChance = $hourly['precipitation_probability'][$index] ?? null;

            $byHour[$hour] = [
                'weather_code' => (int) $hourly['weather_code'][$index],
                'temp_c' => (float) $hourly['temperature_2m'][$index],
                'rain_chance' => is_numeric($rainChance) ? (int) round((float) $rainChance) : null,
            ];
        }

        return $byHour === [] ? null : $byHour;
    }

    private function resolveTimezone(DateTimeZone|string|null $timezone): string
    {
        if ($timezone instanceof DateTimeZone) {
            return $timezone->getName();
        }

        if (is_string($timezone) && $timezone !== '') {
            return $timezone;
        }

        return 'Europe/London';
    }
}
