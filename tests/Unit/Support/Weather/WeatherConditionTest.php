<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Weather;

use App\Enums\WeatherCondition;
use Filament\Support\Colors\Color;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WeatherConditionTest extends TestCase
{
    #[DataProvider('wmoCodeProvider')]
    public function test_maps_wmo_codes_to_conditions(int $code, WeatherCondition $expected): void
    {
        $this->assertSame($expected, WeatherCondition::fromWmoCode($code));
    }

    /**
     * @return \Iterator<string, array{int, WeatherCondition}>
     */
    public static function wmoCodeProvider(): \Iterator
    {
        yield 'clear sky' => [0, WeatherCondition::ClearSky];
        yield 'mainly clear' => [1, WeatherCondition::PartlySunny];
        yield 'partly cloudy' => [2, WeatherCondition::PartlySunny];
        yield 'overcast' => [3, WeatherCondition::Cloudy];
        yield 'fog' => [45, WeatherCondition::Foggy];
        yield 'rime fog' => [48, WeatherCondition::Foggy];
        yield 'light drizzle' => [51, WeatherCondition::Drizzle];
        yield 'freezing drizzle' => [57, WeatherCondition::Drizzle];
        yield 'slight rain' => [61, WeatherCondition::LightRain];
        yield 'slight rain showers' => [80, WeatherCondition::LightRain];
        yield 'moderate rain' => [63, WeatherCondition::Rain];
        yield 'heavy rain showers' => [82, WeatherCondition::Rain];
        yield 'slight snow' => [71, WeatherCondition::Snow];
        yield 'snow showers' => [86, WeatherCondition::Snow];
        yield 'thunderstorm' => [95, WeatherCondition::Thunderstorm];
        yield 'thunderstorm with hail' => [99, WeatherCondition::Thunderstorm];
        yield 'unknown falls back to cloudy' => [999, WeatherCondition::Cloudy];
    }

    public function test_every_condition_has_label_lucide_icon_and_color(): void
    {
        $allowedColors = [
            Color::Amber,
            Color::Gray,
            Color::Blue,
            Color::Sky,
            Color::Red,
        ];

        foreach (WeatherCondition::cases() as $condition) {
            $this->assertNotEmpty($condition->label());
            $this->assertStringStartsWith('lucide-', $condition->getIcon());
            $this->assertContains($condition->getColor(), $allowedColors);
        }
    }
}
