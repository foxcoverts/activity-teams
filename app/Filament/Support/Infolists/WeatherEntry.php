<?php

namespace App\Filament\Support\Infolists;

use App\Models\Booking;
use App\Services\OpenMeteoWeatherService;
use App\Support\Palette;
use App\Support\Weather\BookingForecast;
use App\Support\Weather\DailyForecast;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Text;
use Filament\Support\Enums\Size;
use Illuminate\Support\HtmlString;
use WeakMap;

final class WeatherEntry
{
    /** @var WeakMap<Booking, BookingForecast|null>|null */
    private static ?WeakMap $resolved = null;

    /** @return array<string, string|int|float> */
    public static function sectionAttributes(Booking $record): array
    {
        $forecast = self::forecast($record);
        if (! $forecast instanceof BookingForecast) {
            return [];
        }

        $fetchedAt = $forecast->fetchedAt;

        return [
            'x-data' => 'bookingWeather',
            'data-weather-fetched-at' => $fetchedAt ?? 0,
            'data-weather-fresh-until' => $fetchedAt ? $fetchedAt + BookingForecast::FRESH_SECONDS : 0,
            'data-weather-expires-at' => $fetchedAt ? $fetchedAt + BookingForecast::RETENTION_SECONDS : 0,
            'data-weather-ends-at' => ($record->end_at ?? $record->start_at)->timestamp,
        ];
    }

    public static function make(): TextEntry
    {
        return TextEntry::make('weather_forecast')
            ->label(__('Weather'))
            ->visible(fn (Booking $record): bool => self::forecast($record) instanceof BookingForecast)
            ->visibleJs(fn (Booking $record): ?string => self::forecast($record)?->days === [] ? 'weatherLoading' : null)
            ->placeholder(__('Looking up weather…'))
            ->afterLabel([
                Text::make(__('Updating…'))
                    ->size(Size::Small)
                    ->color(Palette::neutral())
                    ->extraAttributes(['x-cloak' => true, 'x-show' => 'weatherStatus', 'x-text' => 'weatherStatus', 'role' => 'status'])
                    ->visible(fn (Booking $record): bool => self::forecast($record)?->fetchedAt !== null),
            ])
            ->extraAttributes(['x-show' => '!weatherExpired'])
            ->state(function (Booking $record): array {
                $forecasts = self::forecast($record)->days ?? [];
                $isMultiDay = count($forecasts) > 1;

                return array_map(
                    fn (DailyForecast $forecast): string => $forecast->summary(includeDayLabel: $isMultiDay),
                    $forecasts,
                );
            })
            ->listWithLineBreaks()
            ->icon(function (Booking $record): ?string {
                $forecasts = self::forecast($record)->days ?? [];

                return count($forecasts) === 1
                    ? $forecasts[0]->condition->getIcon()
                    : null;
            })
            ->iconColor(function (Booking $record): ?array {
                $forecasts = self::forecast($record)->days ?? [];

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
            ->extraAttributes(['x-show' => '!weatherExpired'])
            ->visible(fn (?Booking $record): bool => $record instanceof Booking && self::forecast($record)?->fetchedAt !== null);
    }

    public static function refresh(Booking $record): void
    {
        resolve(OpenMeteoWeatherService::class)->forecastsForBooking($record);
        self::$resolved?->offsetUnset($record);
    }

    private static function forecast(Booking $record): ?BookingForecast
    {
        self::$resolved ??= new WeakMap;

        if (! self::$resolved->offsetExists($record)) {
            self::$resolved[$record] = resolve(OpenMeteoWeatherService::class)->cachedForecastForBooking($record);
        }

        return self::$resolved[$record];
    }
}
