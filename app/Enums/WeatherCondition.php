<?php

namespace App\Enums;

use Filament\Support\Colors\Color;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum WeatherCondition: string implements HasColor, HasIcon, HasLabel
{
    case ClearSky = 'clear_sky';
    case PartlySunny = 'partly_sunny';
    case Cloudy = 'cloudy';
    case Foggy = 'foggy';
    case Drizzle = 'drizzle';
    case LightRain = 'light_rain';
    case Rain = 'rain';
    case Snow = 'snow';
    case Thunderstorm = 'thunderstorm';

    public static function fromWmoCode(int $code): self
    {
        return match ($code) {
            0 => self::ClearSky,
            1, 2 => self::PartlySunny,
            3 => self::Cloudy,
            45, 48 => self::Foggy,
            51, 53, 55, 56, 57 => self::Drizzle,
            61, 80 => self::LightRain,
            63, 65, 66, 67, 81, 82 => self::Rain,
            71, 73, 75, 77, 85, 86 => self::Snow,
            95, 96, 99 => self::Thunderstorm,
            default => self::Cloudy,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ClearSky => 'Clear sky',
            self::PartlySunny => 'Partly sunny',
            self::Cloudy => 'Cloudy',
            self::Foggy => 'Foggy',
            self::Drizzle => 'Drizzle',
            self::LightRain => 'Light rain',
            self::Rain => 'Rain',
            self::Snow => 'Snow',
            self::Thunderstorm => 'Thunderstorm',
        };
    }

    public function getLabel(): string
    {
        return __($this->label());
    }

    /**
     * @return array<int, string>
     */
    public function getColor(): array
    {
        return match ($this) {
            self::ClearSky, self::PartlySunny => Color::Amber,
            self::Cloudy, self::Foggy => Color::Gray,
            self::Drizzle, self::LightRain, self::Rain => Color::Blue,
            self::Snow => Color::Sky,
            self::Thunderstorm => Color::Red,
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::ClearSky => 'lucide-sun',
            self::PartlySunny => 'lucide-cloud-sun',
            self::Cloudy => 'lucide-cloudy',
            self::Foggy => 'lucide-cloud-fog',
            self::Drizzle => 'lucide-cloud-drizzle',
            self::LightRain => 'lucide-cloud-sun-rain',
            self::Rain => 'lucide-cloud-rain',
            self::Snow => 'lucide-cloud-snow',
            self::Thunderstorm => 'lucide-cloud-lightning',
        };
    }

    public function severity(): int
    {
        return match ($this) {
            self::ClearSky => 1,
            self::PartlySunny => 2,
            self::Cloudy => 3,
            self::Foggy => 4,
            self::Drizzle => 5,
            self::LightRain => 6,
            self::Rain => 7,
            self::Snow => 8,
            self::Thunderstorm => 9,
        };
    }
}
