<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\Venues\Pages\ListVenues;
use App\Models\User;
use App\Models\Venue;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class VenueResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
    }

    public function test_the_venue_list_is_sorted_by_name(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $zebra = Venue::factory()->create(['name' => 'Zebra']);
        $archery = Venue::factory()->create(['name' => 'Archery']);
        $climbing = Venue::factory()->create(['name' => 'Climbing']);

        $this->actingAs($admin);

        Livewire::test(ListVenues::class)
            ->assertCanSeeTableRecords([$archery, $climbing, $zebra], inOrder: true);
    }

    public function test_the_venue_list_can_search_by_name_and_address_fields(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $climbing = Venue::factory()->create([
            'name' => 'Climbing Wall',
            'city' => 'Leicester',
        ]);
        $other = Venue::factory()->create([
            'name' => 'Shooting Range',
            'city' => 'Kirkby Mallory',
        ]);

        $this->actingAs($admin);

        Livewire::test(ListVenues::class)
            ->searchTable('climb')
            ->assertCanSeeTableRecords([$climbing])
            ->assertCanNotSeeTableRecords([$other])
            ->searchTable('Kirkby')
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$climbing]);
    }
}
