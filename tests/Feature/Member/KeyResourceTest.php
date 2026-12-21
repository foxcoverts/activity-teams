<?php

declare(strict_types=1);

namespace Tests\Feature\Member;

use App\Filament\Member\Resources\Keys\KeyResource;
use App\Filament\Member\Resources\Keys\Pages\ListKeys;
use App\Models\Key;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class KeyResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
    }

    public function test_the_key_ring_list_is_sorted_by_name(): void
    {
        $member = User::factory()->teamMember()->create();
        $zebra = Key::factory()->heldBy($member)->create(['name' => 'Zebra']);
        $archery = Key::factory()->heldBy($member)->create(['name' => 'Archery']);
        $climbing = Key::factory()->heldBy($member)->create(['name' => 'Climbing']);

        $this->actingAs($member);

        Livewire::test(ListKeys::class)
            ->assertCanSeeTableRecords([$archery, $climbing, $zebra], inOrder: true);
    }

    public function test_my_keys_appears_in_navigation_only_when_the_member_holds_a_key(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);
        $this->assertFalse(KeyResource::shouldRegisterNavigation());
        $this->assertTrue(KeyResource::canViewAny());

        // Eligible members may open the empty list; do not 403 just because none are held.
        $this->get(KeyResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('No keys recorded.'));

        Key::factory()->heldBy($member)->create();

        $this->assertTrue(KeyResource::shouldRegisterNavigation());
    }
}
