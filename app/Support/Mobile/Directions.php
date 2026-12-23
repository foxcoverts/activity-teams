<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Support\Coords;
use App\Support\Location;

/**
 * Navigation links to a venue, one per map app. Uses the map pin when there is one, otherwise the address.
 * A country on its own is not an address: venues default to one.
 * Which links a phone offers is decided on the device (`resources/js/mobile/directions.js`).
 */
final class Directions
{
    /**
     * @return ?array{google: string, waze: string, apple: string, geo: string}
     */
    public static function to(?Location $location, ?Coords $coords): ?array
    {
        if ($coords instanceof Coords) {
            $point = self::number($coords->latitude).','.self::number($coords->longitude);
            $label = $location instanceof Location && filled($location->name) ? '('.rawurlencode($location->name).')' : '';

            return [
                'google' => 'https://www.google.com/maps/dir/?api=1&destination='.$point,
                'waze' => 'https://waze.com/ul?ll='.$point.'&navigate=yes',
                'apple' => 'https://maps.apple.com/?daddr='.$point,
                'geo' => 'geo:0,0?q='.$point.$label,
            ];
        }

        $address = $location instanceof Location ? $location->addressArray() : [];

        if (! $location instanceof Location || array_diff_key($address, ['country_name' => true]) === []) {
            return null;
        }

        $query = rawurlencode(implode(', ', array_filter([$location->name, ...array_values($address)])));

        return [
            'google' => 'https://www.google.com/maps/dir/?api=1&destination='.$query,
            'waze' => 'https://waze.com/ul?q='.$query.'&navigate=yes',
            'apple' => 'https://maps.apple.com/?daddr='.$query,
            'geo' => 'geo:0,0?q='.$query,
        ];
    }

    /**
     * @return array{google: string, waze: string, apple: string, geo: string}
     */
    public static function appLabels(): array
    {
        return [
            'google' => __('Google Maps'),
            'waze' => __('Waze'),
            'apple' => __('Apple Maps'),
            'geo' => __('Choose on this phone'),
        ];
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    }
}
