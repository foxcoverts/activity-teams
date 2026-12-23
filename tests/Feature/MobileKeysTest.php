<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Resources\Keys\KeyResource;
use App\Models\Key;
use App\Models\Lock;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileKeysTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('mobile.keys'))->assertRedirect();
        $this->get(route('mobile.data.keys'))->assertRedirect();
    }

    public function test_member_sees_only_the_keys_they_hold(): void
    {
        $member = User::factory()->teamMember()->create();
        $other = User::factory()->teamMember()->create();
        $store = Lock::factory()->create(['name' => 'Store room']);
        $mine = Key::factory()->heldBy($member)->unlocks($store)->create(['name' => 'Blue fob']);
        Key::factory()->heldBy($other)->create(['name' => 'Red fob']);

        $this->actingAs($member)
            ->get(route('mobile.keys'))
            ->assertOk()
            ->assertSee('Blue fob')
            ->assertSee('Store room')
            ->assertSeeHtml('href="'.route('mobile.keys.show', $mine).'"')
            ->assertDontSee('Red fob')
            ->assertSeeHtml(MobileUrl::fullSite(KeyResource::getUrl(panel: 'member')));

        $this->getJson(route('mobile.data.keys'))
            ->assertOk()
            ->assertJsonCount(1, 'keys')
            ->assertJsonPath('keys.0.name', 'Blue fob');
    }

    public function test_holder_opens_a_key_and_sees_what_it_unlocks(): void
    {
        $member = User::factory()->teamMember()->create();
        $key = Key::factory()->heldBy($member)->unlocks(Lock::factory()->create(['name' => 'Store room']))->create();

        $this->actingAs($member)
            ->get(route('mobile.keys.show', $key))
            ->assertOk()
            ->assertSee('Store room');

        $this->getJson(route('mobile.data.keys.show', $key))
            ->assertOk()
            ->assertJsonPath('key.unlocks.0', 'Store room');
    }

    public function test_key_with_no_locks_says_so(): void
    {
        $member = User::factory()->teamMember()->create();
        $key = Key::factory()->heldBy($member)->create();

        $this->actingAs($member)
            ->get(route('mobile.keys.show', $key))
            ->assertOk()
            ->assertSee(__('This key opens no locks.'));
    }

    public function test_someone_elses_key_is_not_found(): void
    {
        $member = User::factory()->teamMember()->create();
        $key = Key::factory()->heldBy(User::factory()->teamMember()->create())->create();

        $this->actingAs($member)->get(route('mobile.keys.show', $key))->assertNotFound();
        $this->getJson(route('mobile.data.keys.show', $key))->assertNotFound();
    }

    public function test_empty_state_and_more_menu(): void
    {
        $this->actingAs(User::factory()->teamMember()->create())
            ->get(route('mobile.keys'))
            ->assertOk()
            ->assertSee(__('No keys recorded.'));

        $this->get(route('mobile.more'))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.keys').'"');
    }

    public function test_filament_key_urls_map_to_mobile_and_back(): void
    {
        $key = Key::factory()->create();
        $filament = KeyResource::getUrl('view', ['record' => $key], panel: 'member');

        $this->assertSame(route('mobile.keys.show', $key, absolute: false), MobileUrl::toMobile($filament));
        $this->assertSame($filament, MobileUrl::toFilament(route('mobile.keys.show', $key)));
        $this->assertSame(KeyResource::getUrl(panel: 'member'), MobileUrl::toFilament(route('mobile.keys')));
    }
}
