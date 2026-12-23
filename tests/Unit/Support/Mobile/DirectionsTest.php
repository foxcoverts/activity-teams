<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Mobile;

use App\Support\Coords;
use App\Support\Location;
use App\Support\Mobile\Directions;
use PHPUnit\Framework\TestCase;

final class DirectionsTest extends TestCase
{
    public function test_links_use_the_map_pin_when_there_is_one(): void
    {
        $links = Directions::to($this->location(), new Coords(52.636200, -1.133197));

        $this->assertSame([
            'google' => 'https://www.google.com/maps/dir/?api=1&destination=52.6362,-1.133197',
            'waze' => 'https://waze.com/ul?ll=52.6362,-1.133197&navigate=yes',
            'apple' => 'https://maps.apple.com/?daddr=52.6362,-1.133197',
            'geo' => 'geo:0,0?q=52.6362,-1.133197(Tower%20Wall)',
        ], $links);
    }

    public function test_links_fall_back_to_the_address(): void
    {
        $links = Directions::to($this->location(), null);

        $query = 'Tower%20Wall%2C%201%20High%20Street%2C%20Leicester%2C%20LE1%201AA';

        $this->assertSame([
            'google' => 'https://www.google.com/maps/dir/?api=1&destination='.$query,
            'waze' => 'https://waze.com/ul?q='.$query.'&navigate=yes',
            'apple' => 'https://maps.apple.com/?daddr='.$query,
            'geo' => 'geo:0,0?q='.$query,
        ], $links);
    }

    public function test_the_country_joins_the_address_search(): void
    {
        $links = Directions::to(new Location('Tower Wall', null, null, null, null, 'LE1 1AA', 'GB'), null);

        $this->assertSame('geo:0,0?q=Tower%20Wall%2C%20LE1%201AA%2C%20United%20Kingdom', $links['geo'] ?? null);
    }

    public function test_there_are_no_links_without_a_pin_or_an_address(): void
    {
        $this->assertNull(Directions::to(new Location('Somewhere', null, null, null, null, null, null), null));
        $this->assertNull(Directions::to(new Location('Somewhere', null, null, null, null, null, 'GB'), null));
        $this->assertNull(Directions::to(null, null));
    }

    private function location(): Location
    {
        return new Location('Tower Wall', '1 High Street', null, 'Leicester', null, 'LE1 1AA', null);
    }
}
