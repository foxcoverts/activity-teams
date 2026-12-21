<?php

declare(strict_types=1);

namespace App\Support\Weather;

use App\Enums\WeatherCondition;

final class BookingDebriefWeatherMapper
{
    /**
     * Map legacy free-text debrief weather to a typed condition (or null).
     */
    public static function toCondition(?string $legacy): ?WeatherCondition
    {
        if ($legacy === null) {
            return null;
        }

        $trimmed = trim($legacy);

        if ($trimmed === '' || in_array($trimmed, ['Indoors', '-', 'Unknown'], true)) {
            return null;
        }

        $fromValue = WeatherCondition::tryFrom($trimmed);

        if ($fromValue instanceof WeatherCondition) {
            return $fromValue;
        }

        return match (mb_strtolower($trimmed)) {
            'clear', 'clear sky', 'dry' => WeatherCondition::ClearSky,
            'partly sunny', 'partly cloudy' => WeatherCondition::PartlySunny,
            'overcast', 'cloudy', 'windy' => WeatherCondition::Cloudy,
            'foggy', 'fog' => WeatherCondition::Foggy,
            'drizzle' => WeatherCondition::Drizzle,
            'light rain' => WeatherCondition::LightRain,
            'wet', 'rain' => WeatherCondition::Rain,
            'snow' => WeatherCondition::Snow,
            'thunderstorm', 'thunder' => WeatherCondition::Thunderstorm,
            default => null,
        };
    }
}
