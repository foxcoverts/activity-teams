<?php

declare(strict_types=1);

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

final class MobileShellTest extends TestCase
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
            ->assertSee(__("You're all caught up"))
            ->assertSeeHtml('data-mobile-sync')
            ->assertSeeHtml('color-scheme')
            ->assertSeeHtml('mobile.appearance')
            ->assertSeeHtml('dark:bg-zinc-950')
            ->assertSeeHtml('dark:bg-zinc-900')
            ->assertSeeHtml('mobile-main')
            ->assertSeeHtml('mobile-header')
            ->assertSeeHtml('mobile-tab-bar')
            ->assertSeeHtml('data-mobile-nav="tab"')
            ->assertSeeHtml('data-mobile-ptr')
            ->assertSeeHtml('data-mobile-nav-progress')
            ->assertSeeHtml('data-mobile-nav-loading')
            ->assertSeeHtml(__('Loading…'))
            ->assertSeeHtml(__('Pull to refresh'));

        $this->get(route('mobile.bookings'))
            ->assertOk()
            ->assertSeeHtml(__('Nothing on your rota right now.'))
            ->assertSeeHtml(__('Open on full site'))
            ->assertSeeHtml(MobileUrl::fullSite(BookingResource::getUrl(panel: 'member')));

        $this->get(route('mobile.inbox'))
            ->assertOk()
            ->assertSeeHtml(__('Nothing in your inbox right now.'))
            ->assertSeeHtml(__('Open on full site'))
            ->assertSeeHtml(MobileUrl::fullSite(InboxResource::getUrl(panel: 'member')));

        $more = $this->get(route('mobile.more'))
            ->assertOk()
            ->assertSeeHtml(__('Report an incident'))
            ->assertSeeHtml(__('Account'))
            ->assertSeeHtml(route('mobile.more.account'))
            ->assertSeeHtml(__('Teams'))
            ->assertSeeHtml(route('mobile.more.teams'))
            ->assertSeeHtml(__('Settings'))
            ->assertSeeHtml(route('mobile.settings'))
            ->assertSeeHtml(__('View full site'));

        $this->assertMatchesRegularExpression(
            '/href="'.preg_quote(route('mobile.more.account'), '/').'"[^>]*data-mobile-prefetch="menu"/',
            $more->content(),
        );

        $this->assertGreaterThanOrEqual(
            8,
            substr_count($more->content(), 'data-slot="icon"'),
            'Each More row should render a leading icon (plus trailing affordances).',
        );

        $this->get(route('mobile.more.account'))
            ->assertOk()
            ->assertSeeHtml(__('Details'))
            ->assertSeeHtml(__('Feeds'))
            ->assertSeeHtml(__('Notifications'))
            ->assertSeeHtml(__('Security'))
            ->assertSeeHtml(__('Your data'))
            ->assertSeeHtml('data-mobile-nav="back"')
            ->assertSeeHtml('action="'.route('filament.member.auth.logout').'"')
            ->assertSeeHtml(__('Sign out'));

        $team = $member->teams()->firstOrFail();

        $this->get(route('mobile.more.teams'))
            ->assertOk()
            ->assertSeeHtml($team->name)
            ->assertSeeHtml('src="'.e(Avatars::teamUrl($team, 40)).'"')
            ->assertDontSeeHtml('heroicon-o-user-group')
            ->assertSeeHtml('data-mobile-nav="back"');

        $this->get(route('mobile.settings'))
            ->assertOk()
            ->assertSeeHtml(__('Appearance'))
            ->assertSeeHtml(__('System'))
            ->assertSeeHtml(__('Light'))
            ->assertSeeHtml(__('Dark'))
            ->assertSeeHtml('data-mobile-appearance')
            ->assertSeeHtml('data-appearance="system"')
            ->assertSeeHtml(__('Directions app'))
            ->assertSeeHtml('data-directions-choice="ask"')
            ->assertSeeHtml(route('mobile.more'));
    }

    public function test_tab_bar_links_stay_on_mobile_routes(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $html = $this->get(route('mobile.home'))
            ->assertOk()
            ->content();

        $this->assertStringContainsString(route('mobile.home'), $html);
        $this->assertStringContainsString(route('mobile.bookings'), $html);
        $this->assertStringContainsString(route('mobile.inbox'), $html);
        $this->assertStringContainsString(route('mobile.more'), $html);
        $this->assertMatchesRegularExpression(
            '/href="'.preg_quote(route('mobile.more'), '/').'"[^>]*data-mobile-prefetch="menu"/',
            $html,
        );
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

    public function test_account_sign_out_ends_the_session_and_opens_sign_in(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->post(route('filament.member.auth.logout'))
            ->assertRedirect(route('filament.member.auth.login'));

        $this->assertGuest();

        $this->get(route('filament.member.auth.login'))
            ->assertOk()
            ->assertSeeHtml("const viewer = ''")
            ->assertSeeHtml("localStorage.getItem('mobile.viewer') !== viewer");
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
