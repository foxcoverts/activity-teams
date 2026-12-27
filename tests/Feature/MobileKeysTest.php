<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Resources\Keys\KeyResource;
use App\Models\Activity;
use App\Models\Key;
use App\Models\Lock;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\KeyPassedToNotification;
use App\Notifications\KeyReturnedToCupboardNotification;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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

    public function test_key_screen_offers_a_member_list_and_a_cupboard_button(): void
    {
        [$team, $lock] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $receiver = User::factory()->teamMember($team)->create(['name' => 'Alex Receiver']);
        $key = Key::factory()->heldBy($holder)->unlocks($lock)->create();

        $response = $this->actingAs($holder)
            ->get(route('mobile.keys.show', $key))
            ->assertOk()
            ->assertSeeHtml('data-mobile-key-pass-member')
            ->assertSeeHtml('data-mobile-select')
            ->assertSeeHtml('name="holder_id"')
            ->assertSeeHtml('data-mobile-key-pass-cupboard')
            ->assertSeeHtml('action="'.route('mobile.keys.pass', $key).'"')
            ->assertSeeHtml('value="'.$receiver->id.'"')
            ->assertSee('Alex Receiver')
            ->assertSee(__('Return to cupboard'))
            ->assertSeeHtml('data-mobile-sheet-open="return-to-cupboard"')
            ->assertSeeHtml('<template data-mobile-sheet="return-to-cupboard">')
            ->assertDontSeeHtml('<optgroup');

        $this->assertMatchesRegularExpression(
            '/<script type="application\/json" data-mobile-select-options>.*"avatar_url":"[^"]+".*<\/script>/s',
            $response->content(),
        );

        $this->getJson(route('mobile.data.keys.show', $key))
            ->assertOk()
            ->assertJsonPath('key.pass.can_pass', true)
            ->assertJsonPath('key.pass.cupboard', true)
            ->assertJsonCount(1, 'key.pass.members')
            ->assertJsonPath('key.pass.members.0.label', 'Alex Receiver');
    }

    public function test_key_without_interested_teams_can_only_go_back_to_the_cupboard(): void
    {
        $member = User::factory()->teamMember()->create();
        $key = Key::factory()->heldBy($member)->create();

        $this->actingAs($member)
            ->get(route('mobile.keys.show', $key))
            ->assertOk()
            ->assertSeeHtml('data-mobile-key-pass-cupboard')
            ->assertDontSeeHtml('data-mobile-key-pass-member');

        $this->getJson(route('mobile.data.keys.show', $key))
            ->assertOk()
            ->assertJsonPath('key.pass.cupboard', true)
            ->assertJsonCount(0, 'key.pass.members');
    }

    public function test_holder_passes_the_key_to_a_member(): void
    {
        Notification::fake();

        [$team, $lock] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $receiver = User::factory()->teamMember($team)->create();
        $key = Key::factory()->heldBy($holder)->unlocks($lock)->create();

        $this->actingAs($holder)
            ->post(route('mobile.keys.pass', $key), ['holder_id' => $receiver->id])
            ->assertRedirect(route('mobile.keys'))
            ->assertSessionHas('status', __('Key passed'));

        $this->assertSame($receiver->id, $key->fresh()->holder_id);
        Notification::assertSentTo($receiver, KeyPassedToNotification::class);
    }

    public function test_returning_the_key_to_the_cupboard_asks_first(): void
    {
        Notification::fake();

        [$team, $lock] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $key = Key::factory()->heldBy($holder)->unlocks($lock)->create();

        $this->actingAs($holder)
            ->post(route('mobile.keys.pass', $key), ['holder_id' => Key::CUPBOARD])
            ->assertRedirect(route('mobile.keys.show', $key))
            ->assertSessionHas('mobile_key_cupboard_confirm', true);

        $this->assertSame($holder->id, $key->fresh()->holder_id);
        Notification::assertNothingSent();

        $this->get(route('mobile.keys.show', $key))
            ->assertOk()
            ->assertSeeHtml('data-mobile-key-cupboard-confirm')
            ->assertSee(__('Yes, return to cupboard'))
            ->assertDontSeeHtml('data-mobile-key-pass-cupboard');
    }

    public function test_holder_returns_the_key_to_the_cupboard(): void
    {
        Notification::fake();

        [$team, $lock] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create();
        $holder = User::factory()->teamMember($team)->create();
        $key = Key::factory()->heldBy($holder)->unlocks($lock)->create();

        $this->actingAs($holder)
            ->post(route('mobile.keys.pass', $key), ['holder_id' => Key::CUPBOARD, 'confirmed' => '1'])
            ->assertRedirect(route('mobile.keys'));

        $this->assertNull($key->fresh()->holder_id);
        Notification::assertSentTo($manager, KeyReturnedToCupboardNotification::class);
    }

    public function test_an_ineligible_recipient_returns_to_the_key_with_an_error(): void
    {
        [$team, $lock] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $outsider = User::factory()->teamMember(Team::factory()->create())->create();
        $key = Key::factory()->heldBy($holder)->unlocks($lock)->create();

        $this->actingAs($holder)
            ->post(route('mobile.keys.pass', $key), ['holder_id' => $outsider->id])
            ->assertRedirect(route('mobile.keys.show', $key))
            ->assertSessionHasErrors('holder_id');

        $this->assertSame($holder->id, $key->fresh()->holder_id);

        $this->post(route('mobile.keys.pass', $key), [])
            ->assertSessionHasErrors('holder_id');
    }

    public function test_only_the_holder_can_pass_from_mobile(): void
    {
        [$team, $lock] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $manager = User::factory()->teamManager($team)->create();
        $key = Key::factory()->heldBy($holder)->unlocks($lock)->create();

        $this->actingAs($member)
            ->post(route('mobile.keys.pass', $key), ['holder_id' => $member->id])
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('mobile.keys.pass', $key), ['holder_id' => $member->id])
            ->assertNotFound();

        $this->assertSame($holder->id, $key->fresh()->holder_id);
    }

    public function test_filament_key_urls_map_to_mobile_and_back(): void
    {
        $key = Key::factory()->create();
        $filament = KeyResource::getUrl('view', ['record' => $key], panel: 'member');

        $this->assertSame(route('mobile.keys.show', $key, absolute: false), MobileUrl::toMobile($filament));
        $this->assertSame($filament, MobileUrl::toFilament(route('mobile.keys.show', $key)));
        $this->assertSame(KeyResource::getUrl(panel: 'member'), MobileUrl::toFilament(route('mobile.keys')));
    }

    /**
     * @return array{Team, Lock}
     */
    private function climbingTeam(): array
    {
        $team = Team::factory()->create();
        $activity = Activity::factory()->create();
        $venue = Venue::factory()->create();
        $team->activities()->sync([$activity->id]);
        $team->venues()->sync([$venue->id]);

        return [$team, Lock::factory()->requiredFor($activity, $venue)->create(['name' => 'Climbing store'])];
    }
}
