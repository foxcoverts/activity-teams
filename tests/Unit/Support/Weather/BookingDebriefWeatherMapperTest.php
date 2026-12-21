<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Weather;

use App\Enums\WeatherCondition;
use App\Support\Weather\BookingDebriefWeatherMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingDebriefWeatherMapperTest extends TestCase
{
    #[DataProvider('legacyWeatherProvider')]
    public function test_maps_legacy_free_text(?string $legacy, ?WeatherCondition $expected): void
    {
        $this->assertSame($expected, BookingDebriefWeatherMapper::toCondition($legacy));
    }

    /**
     * @return \Iterator<string, array{string|null, WeatherCondition|null}>
     */
    public static function legacyWeatherProvider(): \Iterator
    {
        yield 'null' => [null, null];
        yield 'blank' => ['', null];
        yield 'indoors' => ['Indoors', null];
        yield 'dash' => ['-', null];
        yield 'unknown' => ['Unknown', null];
        yield 'overcast' => ['Overcast', WeatherCondition::Cloudy];
        yield 'clear' => ['Clear', WeatherCondition::ClearSky];
        yield 'dry' => ['Dry', WeatherCondition::ClearSky];
        yield 'wet' => ['Wet', WeatherCondition::Rain];
        yield 'windy' => ['Windy', WeatherCondition::Cloudy];
        yield 'enum value' => ['light_rain', WeatherCondition::LightRain];
        yield 'unmatched' => ['Hailstones', null];
    }
}
