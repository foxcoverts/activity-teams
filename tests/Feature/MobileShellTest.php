<?php

namespace Tests\Feature;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Models\User;
use App\Support\Avatars;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\StickyFullSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_sign_in_from_mobile_home(): void
    {
        $this->get(route('mobile.home'))
            ->assertRedirect(route('filament.member.auth.login'));
    }

    public function test_member_can_open_each_mobile_tab_root(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->get(route('mobile.home'))
            ->assertOk()
            ->assertSee(__('You\'re all caught up'))
            ->assertSee('data-mobile-sync', false)
            ->assertSee('color-scheme', false)
            ->assertSee('mobile.appearance', false)
            ->assertSee('dark:bg-zinc-950', false)
            ->assertSee('dark:bg-zinc-900', false)
            ->assertSee('mobile-main', false)
            ->assertSee('mobile-header', false)
            ->assertSee('mobile-tab-bar', false)
            ->assertSee('data-mobile-nav="tab"', false)
            ->assertSee('data-mobile-ptr', false)
            ->assertSee(__('Pull to refresh'), false);

        $this->get(route('mobile.bookings'))
            ->assertOk()
            ->assertSee(__('Nothing on your rota right now.'), false)
            ->assertSee(__('Open on full site'), false)
            ->assertSee(MobileUrl::fullSite(BookingResource::getUrl(panel: 'member')), false);

        $this->get(route('mobile.inbox'))
            ->assertOk()
            ->assertSee(__('Nothing in your inbox right now.'), false)
            ->assertSee(__('Open on full site'), false)
            ->assertSee(MobileUrl::fullSite(InboxResource::getUrl(panel: 'member')), false);

        $more = $this->get(route('mobile.more'))
            ->assertOk()
            ->assertSee(__('Report an incident'), false)
            ->assertSee(__('Account'), false)
            ->assertSee(route('mobile.more.account'), false)
            ->assertSee(__('Teams'), false)
            ->assertSee(route('mobile.more.teams'), false)
            ->assertSee(__('Settings'), false)
            ->assertSee(route('mobile.settings'), false)
            ->assertSee(__('View full site'), false);

        $this->assertGreaterThanOrEqual(
            8,
            substr_count($more->getContent(), 'data-slot="icon"'),
            'Each More row should render a leading icon (plus trailing affordances).',
        );

        $this->get(route('mobile.more.account'))
            ->assertOk()
            ->assertSee(__('Details'), false)
            ->assertSee(__('Feeds'), false)
            ->assertSee(__('Notifications'), false)
            ->assertSee(__('Security'), false)
            ->assertSee(__('Your data'), false)
            ->assertSee('data-mobile-nav="back"', false);

        $team = $member->teams()->firstOrFail();

        $this->get(route('mobile.more.teams'))
            ->assertOk()
            ->assertSee($team->name, false)
            ->assertSeeHtml('src="'.e(Avatars::teamUrl($team, 40)).'"')
            ->assertDontSee('heroicon-o-user-group', false)
            ->assertSee('data-mobile-nav="back"', false);

        $this->get(route('mobile.settings'))
            ->assertOk()
            ->assertSee(__('Appearance'), false)
            ->assertSee(__('System'), false)
            ->assertSee(__('Light'), false)
            ->assertSee(__('Dark'), false)
            ->assertSee('data-mobile-appearance', false)
            ->assertSee('data-appearance="system"', false)
            ->assertSee(route('mobile.more'), false);
    }

    public function test_tab_bar_links_stay_on_mobile_routes(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $html = $this->get(route('mobile.home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(route('mobile.home'), $html);
        $this->assertStringContainsString(route('mobile.bookings'), $html);
        $this->assertStringContainsString(route('mobile.inbox'), $html);
        $this->assertStringContainsString(route('mobile.more'), $html);
    }

    public function test_view_full_site_sets_sticky_flag_and_opens_filament_home(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->assertFalse(StickyFullSite::enabled());

        $this->get(route('mobile.full-site'))
            ->assertRedirect(Dashboard::getUrl(panel: 'member'));

        $this->assertTrue(StickyFullSite::enabled());
    }

    public function test_mobile_ok_probe_returns_json_for_signed_in_members(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->getJson(route('mobile.api.ok'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('viewer.id', (string) $member->getKey())
            ->assertJsonStructure(['csrf_token'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
