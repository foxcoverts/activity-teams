<?php

namespace App\Filament\Support\Infolists;

use App\Models\Booking;
use App\Services\OpenMeteoWeatherService;
use App\Support\Palette;
use App\Support\Weather\DailyForecast;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Text;
use Filament\Support\Enums\Size;
use Illuminate\Support\HtmlString;
use WeakMap;

final class WeatherEntry
{
    /** @var WeakMap<Booking, list<DailyForecast>>|null */
    private static ?WeakMap $resolved = null;

    public static function make(): TextEntry
    {
        return TextEntry::make('weather_forecast')
            ->label(__('Weather'))
            ->visible(fn (Booking $record): bool => self::forecastsFor($record) !== [])
            ->state(function (Booking $record): array {
                $forecasts = self::forecastsFor($record);
                $isMultiDay = count($forecasts) > 1;

                return array_map(
                    fn (DailyForecast $forecast): string => $forecast->summary(includeDayLabel: $isMultiDay),
                    $forecasts,
                );
            })
            ->listWithLineBreaks()
            ->icon(function (Booking $record): ?string {
                $forecasts = self::forecastsFor($record);

                return count($forecasts) === 1
                    ? $forecasts[0]->condition->getIcon()
                    : null;
            })
            ->iconColor(function (Booking $record): ?array {
                $forecasts = self::forecastsFor($record);

                return count($forecasts) === 1
                    ? $forecasts[0]->condition->getColor()
                    : null;
            });
    }

    public static function attribution(): Text
    {
        return Text::make(new HtmlString(
            __('Weather data by :link', [
                'link' => '<a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer" class="underline hover:no-underline">Open-Meteo.com</a>',
            ]),
        ))
            ->size(Size::Small)
            ->color(Palette::neutral())
            ->visible(fn (?Booking $record): bool => $record instanceof Booking && self::forecastsFor($record) !== []);
    }

    /**
     * @return list<DailyForecast>
     */
    public static function forecastsFor(Booking $record): array
    {
        self::$resolved ??= new WeakMap;

        if (! isset(self::$resolved[$record])) {
            self::$resolved[$record] = app(OpenMeteoWeatherService::class)->forecastsForBooking($record);
        }

        return self::$resolved[$record];
    }
}
