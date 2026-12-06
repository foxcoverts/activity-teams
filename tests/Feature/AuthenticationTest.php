<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Filament\Auth\Login;
use App\Filament\Member\Pages\Dashboard;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_displayed(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_login_page_does_not_offer_registration(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('sign up for an account')
            ->assertDontSee(route('filament.member.auth.register'), escape: false);
    }

    public function test_team_member_can_open_bookings_list(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->actingAs($user)
            ->get('/bookings')
            ->assertOk();
    }

    public function test_team_manager_sees_teams_link_in_members_sidebar(): void
    {
        $manager = User::factory()->create();
        $managedTeam = Team::factory()->create(['name' => 'Archery']);
        $managedTeam->grant($manager, MembershipRole::Manager);

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        $this->get('/bookings')
            ->assertOk()
            ->assertSeeTextInOrder(['Home', 'Bookings', 'Teams'])
            ->assertSee('/teams/'.$managedTeam->slug.'/bookings', false);
    }

    public function test_team_member_does_not_see_admin_links_in_members_sidebar(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member)
            ->get('/bookings')
            ->assertOk()
            ->assertSeeTextInOrder([
                'Home',
                'Bookings',
                'News',
                'Personal',
                'Inbox',
                'Qualifications',
            ])
            ->assertDontSee('My keys')
            ->assertDontSee('Admin')
            ->assertDontSee(Filament::getPanel('admin')->getUrl(), false);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesWithoutAdminAccess(): array
    {
        return [
            'team member' => ['teamMember'],
            'team manager' => ['teamManager'],
        ];
    }

    #[DataProvider('rolesWithoutAdminAccess')]
    public function test_roles_without_site_access_cannot_open_the_admin_panel(string $state): void
    {
        $user = User::factory()->{$state}()->create();

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_a_team_manager_can_open_the_teams_panel_without_site_admin_access(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();

        $this->actingAs($manager)
            ->get('/teams')
            ->assertRedirect('/teams/'.$team->slug);

        $this->get('/teams/'.$team->slug)
            ->assertOk()
            ->assertDontSee(Filament::getPanel('admin')->getUrl(), false);
    }

    public function test_oversight_can_open_admin_and_not_teams_without_a_tenant(): void
    {
        $oversight = User::factory()->oversight()->create();

        $this->actingAs($oversight)
            ->get('/admin')
            ->assertOk();
    }

    public function test_a_system_admin_can_open_the_admin_panel(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function suspendedSiteAccessRoles(): array
    {
        return [
            'system admin' => ['systemAdmin'],
            'oversight' => ['oversight'],
        ];
    }

    #[DataProvider('suspendedSiteAccessRoles')]
    public function test_a_suspended_person_cannot_open_the_admin_panel(string $flag): void
    {
        $user = User::factory()->{$flag}()->suspended()->create();

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function panelsWithoutTheirOwnLogin(): array
    {
        return [
            'teams' => ['/teams'],
            'admin' => ['/admin'],
        ];
    }

    #[DataProvider('panelsWithoutTheirOwnLogin')]
    public function test_guests_are_sent_to_the_member_login(string $path): void
    {
        $this->get($path)->assertRedirect(route('filament.member.auth.login'));
    }

    public function test_signing_in_returns_to_the_admin_page_that_was_requested(): void
    {
        $admin = User::factory()->systemAdmin()->create([
            'email' => 'admin@example.test',
        ]);

        $this->get('/admin')->assertRedirect(route('filament.member.auth.login'));

        Filament::setCurrentPanel('member');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'admin@example.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect(url('/admin'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_oversight_sees_the_admin_link_in_the_members_sidebar(): void
    {
        $oversight = User::factory()->oversight()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($oversight);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Admin')
            ->assertSee(Filament::getPanel('admin')->getUrl(), false);
    }

    public function test_the_member_dashboard_renders_the_signed_in_users_gravatar(): void
    {
        $user = User::factory()->teamMember()->create([
            'email' => 'Ada@Example.COM',
        ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('fi-user-avatar', false)
            ->assertSee(
                str_replace('&', '&amp;', Avatars::userUrl($user)),
                false,
            );
    }

    public function test_a_team_manager_does_not_see_the_admin_link_in_the_members_sidebar(): void
    {
        $manager = User::factory()->teamManager()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($manager);

        $this->get('/bookings')
            ->assertOk()
            ->assertSee('Teams')
            ->assertDontSee('Admin')
            ->assertDontSee(Filament::getPanel('admin')->getUrl(), false);
    }

    public function test_teams_sidebar_links_to_admin_for_a_system_admin(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create();

        $this->actingAs($admin)
            ->get('/teams/'.$team->slug)
            ->assertOk()
            ->assertSee(Filament::getPanel('admin')->getUrl(), false);
    }

    public function test_a_system_admin_who_manages_a_team_opens_that_team_from_teams(): void
    {
        Team::factory()->create(['name' => 'Alpha']);
        $zebra = Team::factory()->create(['name' => 'Zebra']);
        $admin = User::factory()->systemAdmin()->teamManager($zebra)->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($admin);

        $this->get('/bookings')
            ->assertOk()
            ->assertSee('/teams/'.$zebra->slug, false);

        $this->get('/teams')
            ->assertRedirect('/teams/'.$zebra->slug);
    }

    public function test_a_system_admin_keeps_a_remembered_unmanaged_team(): void
    {
        $alpha = Team::factory()->create(['name' => 'Alpha']);
        $zebra = Team::factory()->create(['name' => 'Zebra']);
        $admin = User::factory()->systemAdmin()->teamManager($zebra)->create();

        $this->actingAs($admin)
            ->get('/teams/'.$alpha->slug)
            ->assertOk();

        $this->get('/teams')
            ->assertRedirect('/teams/'.$alpha->slug);

        Filament::setCurrentPanel('member');

        $this->get('/bookings')
            ->assertOk()
            ->assertSee('/teams/'.$alpha->slug, false);
    }

    public function test_admin_sidebar_links_to_teams(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Back to teams')
            ->assertSee('/teams/'.$team->slug, false);
    }

    public function test_teams_bookings_index_loads_with_attendees(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $booking->attendees()->attach($member->id, [
            'status' => BookingAttendeeStatus::NeedsAction->value,
            'token' => BookingAttendance::generateToken(),
        ]);

        $team = $manager->managedTeams()->first();

        $this->actingAs($manager)
            ->get('/teams/'.$team->slug.'/bookings')
            ->assertOk();
    }

    public function test_team_manager_can_open_teams_panel(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager)
            ->get('/teams')
            ->assertRedirect('/teams/'.$team->slug);
    }

    public function test_teams_sidebar_links_back_to_members_panel(): void
    {
        $manager = User::factory()->teamManager()->create();
        $admin = User::factory()->systemAdmin()->create();
        $team = $manager->managedTeams()->first();
        $membersUrl = Dashboard::getUrl();

        $this->actingAs($manager)
            ->get('/teams/'.$team->slug)
            ->assertOk()
            ->assertSeeTextInOrder(['Overview', 'Manager', 'Home', 'Manage', 'Setup', 'Personal'])
            ->assertSee('Inbox')
            ->assertDontSee('My keys')
            ->assertSee('Report an incident')
            ->assertDontSee('Admin', false)
            ->assertSee('href="'.$membersUrl.'"', false);

        $this->actingAs($admin)
            ->get('/teams/'.$team->slug)
            ->assertOk()
            ->assertSeeTextInOrder(['Overview', 'Home', 'Manage', 'Setup', 'Admin', 'Personal'])
            ->assertSee('href="'.$membersUrl.'"', false);
    }

    public function test_a_system_admin_without_a_team_does_not_see_teams_in_members(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Admin')
            ->assertDontSee('href="/teams', false);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();
    }

    public function test_admin_sidebar_returns_to_teams_not_home(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $oversight = User::factory()->oversight()->create();
        Team::factory()->create();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSeeTextInOrder(['Admin', 'Back to teams', 'Organisation', 'Teams'])
            ->assertDontSee('>Home<', false);

        $this->actingAs($oversight)
            ->get('/admin')
            ->assertOk()
            ->assertSeeTextInOrder(['Admin', 'Organisation'])
            ->assertDontSee('Back to teams')
            ->assertDontSee('>Home<', false);
    }
}
