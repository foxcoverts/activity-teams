<?php

namespace App\Services;

use App\Enums\WeatherCondition;
use App\Models\Booking;
use App\Support\Coords;
use App\Support\Weather\BookingForecast;
use App\Support\Weather\DailyForecast;
use App\Support\Weather\SessionHours;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * @phpstan-type HourlyMap array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>
 */
class OpenMeteoWeatherService
{
    private const string FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';

    private const string ARCHIVE_URL = 'https://archive-api.open-meteo.com/v1/archive';

    private const int FORECAST_DAYS = 11;

    private const int ARCHIVE_TTL_MINUTES = 60;

    private const int REQUEST_TIMEOUT_SECONDS = 3;

    /**
     * Null means ineligible; an empty forecast means the booking needs a lookup.
     *
     * @phpstan-impure
     */
    public function cachedForecastForBooking(Booking $booking): ?BookingForecast
    {
        $hours = $this->eligibleHours($booking);
        if ($hours === []) {
            return null;
        }

        $key = $this->forecastKey($booking->coords, $this->resolveTimezone($booking->timezone));
        $cached = $this->readForecast($key);
        $days = $this->summarize($cached['hourly'] ?? [], $hours);

        return $days === [] ? new BookingForecast : new BookingForecast($days, $cached['fetched_at']);
    }

    /**
     * @phpstan-impure
     *
     * @return list<DailyForecast>
     */
    public function forecastsForBooking(Booking $booking): array
    {
        $hours = $this->eligibleHours($booking);

        return $hours === [] ? [] : $this->forecastsForCoords($booking->coords, $hours, $this->resolveTimezone($booking->timezone));
    }

    /** @return array<string, list<string>> */
    private function eligibleHours(Booking $booking): array
    {
        if (! $booking->coords instanceof Coords || $booking->start_at === null) {
            return [];
        }

        return DailyForecast::eligibleHoursByDate($booking->start_at, $booking->end_at, now(), $this->resolveTimezone($booking->timezone));
    }

    /**
     * Worst session condition for debrief prefill (forecast hours, then archive gaps). Soft-fails to null.
     */
    public function conditionForBooking(Booking $booking): ?WeatherCondition
    {
        $coords = $booking->coords;

        if (! $coords instanceof Coords || $booking->start_at === null) {
            return null;
        }

        $timezone = $this->resolveTimezone($booking->timezone);
        $hoursByDate = SessionHours::hoursByDate($booking->start_at, $booking->end_at, $timezone);

        if ($hoursByDate === []) {
            return null;
        }

        $roundedLat = round($coords->latitude, 2);
        $roundedLng = round($coords->longitude, 2);

        $hourly = $this->freshForecastHourlyMap($coords, $timezone) ?? [];
        $missingDates = [];

        foreach ($hoursByDate as $date => $hours) {
            foreach ($hours as $hourKey) {
                if (! isset($hourly[$hourKey])) {
                    $missingDates[$date] = true;
                }
            }
        }

        if ($missingDates !== []) {
            $archive = $this->cachedArchiveHourlyMap(
                $roundedLat,
                $roundedLng,
                $timezone,
                min(array_keys($missingDates)),
                max(array_keys($missingDates)),
            );

            if (is_array($archive)) {
                foreach ($archive as $hourKey => $slot) {
                    $hourly[$hourKey] ??= $slot;
                }
            }
        }

        return $this->worstConditionForHours($hourly, $hoursByDate);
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

        $hourly = $this->freshForecastHourlyMap($coords, $timezone, array_merge(...array_values($hoursByDate)));

        return $this->summarize($hourly ?? [], $hoursByDate);
    }

    /**
     * @param  HourlyMap  $cached
     * @param  array<string, list<string>>  $hoursByDate
     * @return list<DailyForecast>
     */
    private function summarize(array $cached, array $hoursByDate): array
    {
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

                if (! $worstCondition instanceof WeatherCondition || $condition->severity() > $worstCondition->severity()) {
                    $worstCondition = $condition;
                }
            }

            if ($temps === [] || ! $worstCondition instanceof WeatherCondition) {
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

    private function forecastKey(Coords $coords, string $timezone): string
    {
        return sprintf('weather:hourly:v2:%.2f:%.2f:%s', round($coords->latitude, 2), round($coords->longitude, 2), $timezone);
    }

    /** @return array{fetched_at: int, hourly: HourlyMap}|null */
    private function readForecast(string $key): ?array
    {
        return Cache::get($key);
    }

    /**
     * @param  list<string>  $hours  Debriefs use the archive for hours missing from the forecast.
     * @return HourlyMap|null
     */
    private function freshForecastHourlyMap(Coords $coords, string $timezone, array $hours = []): ?array
    {
        $key = $this->forecastKey($coords, $timezone);
        $cached = $this->readForecast($key);
        $requested = array_flip($hours);

        if ($cached !== null && now()->timestamp < $cached['fetched_at'] + BookingForecast::FRESH_SECONDS
            && ($hours === [] || array_intersect_key($cached['hourly'], $requested) !== [])) {
            return $cached['hourly'];
        }

        $fetched = $this->fetchForecastHourlyMap(round($coords->latitude, 2), round($coords->longitude, 2), $timezone);

        if ($fetched === null || ($hours !== [] && array_intersect_key($fetched, $requested) === [])) {
            return null;
        }

        Cache::put($key, ['fetched_at' => now()->timestamp, 'hourly' => $fetched], BookingForecast::RETENTION_SECONDS);

        return $fetched;
    }

    /**
     * @return array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>|null
     */
    private function cachedArchiveHourlyMap(
        float $latitude,
        float $longitude,
        string $timezone,
        string $startDate,
        string $endDate,
    ): ?array {
        $cacheKey = sprintf(
            'weather:archive:%.2f:%.2f:%s:%s:%s',
            $latitude,
            $longitude,
            $timezone,
            $startDate,
            $endDate,
        );

        /** @var array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>|null $cached */
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $fetched = $this->fetchArchiveHourlyMap($latitude, $longitude, $timezone, $startDate, $endDate);

        if ($fetched === null) {
            return null;
        }

        Cache::put($cacheKey, $fetched, now()->addMinutes(self::ARCHIVE_TTL_MINUTES));

        return $fetched;
    }

    /**
     * @return array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>|null
     */
    private function fetchForecastHourlyMap(float $latitude, float $longitude, string $timezone): ?array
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

        return $this->parseHourlyMap($response->json('hourly'), withRainChance: true);
    }

    /**
     * @return array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>|null
     */
    private function fetchArchiveHourlyMap(
        float $latitude,
        float $longitude,
        string $timezone,
        string $startDate,
        string $endDate,
    ): ?array {
        try {
            $response = Http::timeout(self::REQUEST_TIMEOUT_SECONDS)->get(self::ARCHIVE_URL, [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'hourly' => 'weather_code,temperature_2m',
                'timezone' => $timezone,
            ]);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        return $this->parseHourlyMap($response->json('hourly'), withRainChance: false);
    }

    /**
     * @return array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>|null
     */
    private function parseHourlyMap(mixed $hourly, bool $withRainChance): ?array
    {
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

            $rainChance = $withRainChance ? ($hourly['precipitation_probability'][$index] ?? null) : null;

            $byHour[$hour] = [
                'weather_code' => (int) $hourly['weather_code'][$index],
                'temp_c' => (float) $hourly['temperature_2m'][$index],
                'rain_chance' => is_numeric($rainChance) ? (int) round((float) $rainChance) : null,
            ];
        }

        return $byHour === [] ? null : $byHour;
    }

    /**
     * @param  array<string, array{weather_code: int, temp_c: float, rain_chance: ?int}>  $hourly
     * @param  array<string, list<string>>  $hoursByDate
     */
    private function worstConditionForHours(array $hourly, array $hoursByDate): ?WeatherCondition
    {
        $worstCondition = null;

        foreach ($hoursByDate as $hours) {
            foreach ($hours as $hourKey) {
                if (! isset($hourly[$hourKey])) {
                    continue;
                }

                $condition = WeatherCondition::fromWmoCode($hourly[$hourKey]['weather_code']);

                if (! $worstCondition instanceof WeatherCondition || $condition->severity() > $worstCondition->severity()) {
                    $worstCondition = $condition;
                }
            }
        }

        return $worstCondition;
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
