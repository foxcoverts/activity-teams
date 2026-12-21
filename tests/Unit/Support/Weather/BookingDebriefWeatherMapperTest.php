<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Weather;

use App\Enums\WeatherCondition;
use App\Support\Weather\BookingDebriefWeatherMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BookingDebriefWeatherMapperTest extends TestCase
{
    #[DataProvider('legacyWeatherProvider')]
    public function test_maps_legacy_free_text(?string $legacy, ?WeatherCondition $expected): void
    {
        $this->assertSame($expected, BookingDebriefWeatherMapper::toCondition($legacy));
    }

    /**
     * @return array<string, array{0: ?string, 1: ?WeatherCondition}>
     */
    public static function legacyWeatherProvider(): array
    {
        return [
            'null' => [null, null],
            'blank' => ['', null],
            'indoors' => ['Indoors', null],
            'dash' => ['-', null],
            'unknown' => ['Unknown', null],
            'overcast' => ['Overcast', WeatherCondition::Cloudy],
            'clear' => ['Clear', WeatherCondition::ClearSky],
            'dry' => ['Dry', WeatherCondition::ClearSky],
            'wet' => ['Wet', WeatherCondition::Rain],
            'windy' => ['Windy', WeatherCondition::Cloudy],
            'enum value' => ['light_rain', WeatherCondition::LightRain],
            'unmatched' => ['Hailstones', null],
        ];
    }
}
