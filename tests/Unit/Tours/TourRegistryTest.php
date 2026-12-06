<?php

namespace Tests\Unit\Tours;

use App\Tours\TourRegistry;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Tours\Fixtures\EarlyTour;
use Tests\Unit\Tours\Fixtures\LateAlphaTour;
use Tests\Unit\Tours\Fixtures\LateBetaTour;

class TourRegistryTest extends TestCase
{
    public function test_all_orders_tours_by_rank_then_key(): void
    {
        $registry = new TourRegistry([LateBetaTour::class, EarlyTour::class, LateAlphaTour::class]);

        $this->assertSame(
            ['fake.early', 'fake.alpha', 'fake.beta'],
            $registry->all()->map->key()->all(),
        );
    }

    public function test_register_tours_merges_without_duplicates(): void
    {
        $registry = new TourRegistry([EarlyTour::class]);

        $registry->registerTours([LateAlphaTour::class]);
        $registry->registerTours([EarlyTour::class]);

        $this->assertSame(['fake.early', 'fake.alpha'], $registry->all()->map->key()->all());
    }

    public function test_set_tours_replaces_the_registered_tours(): void
    {
        $registry = new TourRegistry([EarlyTour::class, LateAlphaTour::class]);

        $registry->setTours([LateBetaTour::class]);

        $this->assertSame(['fake.beta'], $registry->all()->map->key()->all());
    }

    public function test_find_returns_the_tour_with_the_key(): void
    {
        $registry = new TourRegistry([EarlyTour::class, LateAlphaTour::class]);

        $this->assertInstanceOf(LateAlphaTour::class, $registry->find('fake.alpha'));
        $this->assertNull($registry->find('fake.missing'));
    }
}
