<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Models\Booking;
use App\Services\OpenMeteoWeatherService;
use App\Support\Weather\BookingForecast;
use App\Support\Weather\DailyForecast;
use Illuminate\Support\Facades\Date;

/**
 * Cached forecast for the phone booking facts. A cache miss is omitted; `/m` does not fetch live weather.
 */
final readonly class BookingWeatherPresenter
{
    public function __construct(private OpenMeteoWeatherService $weather) {}

    /**
     * @return ?array{
     *     days: list<array{
     *         date: string,
     *         day_label: ?string,
     *         condition: string,
     *         condition_label: string,
     *         temperature: string,
     *         icon: string,
     *         color: array<int, string>,
     *         tone: ?array{bg: string, fg: string, fg_dark: string, accent: string}
     *     }>,
     *     attribution_url: string,
     *     attribution_label: string
     * }
     */
    public function for(Booking $booking): ?array
    {
        $forecast = $this->weather->cachedForecastForBooking($booking);

        if (! $forecast instanceof BookingForecast || $forecast->days === []) {
            return null;
        }

        $multiDay = count($forecast->days) > 1;

        return [
            'days' => array_map(
                fn (DailyForecast $day): array => [
                    'date' => $day->date,
                    'day_label' => $multiDay
                        ? (Date::createFromFormat('Y-m-d', $day->date)?->format('D j M') ?? $day->date)
                        : null,
                    'condition' => $day->condition->value,
                    'condition_label' => $day->condition->getLabel(),
                    'temperature' => $day->minTempC === $day->maxTempC
                        ? "{$day->minTempC} °C"
                        : "{$day->minTempC}–{$day->maxTempC} °C",
                    'icon' => $day->condition->getIcon(),
                    'color' => $day->condition->getColor(),
                    'tone' => ChipTone::vars($day->condition->getColor()),
                ],
                $forecast->days,
            ),
            'attribution_url' => 'https://open-meteo.com/',
            'attribution_label' => 'Open-Meteo.com',
        ];
    }
}
