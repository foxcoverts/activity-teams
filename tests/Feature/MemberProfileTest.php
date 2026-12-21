<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Auth\EditProfile;
use App\Filament\Member\Clusters\Account;
use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Pages\Feeds;
use App\Filament\Member\Pages\NotificationSettings;
use App\Filament\Member\Pages\Security;
use App\Filament\Member\Pages\YourData;
use App\Models\User;
use App\Support\Avatars;
use App\Support\PasswordPolicy;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Tests\TestCase;

final class MemberProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_can_update_their_profile_contact_details(): void
    {
        $user = User::factory()->teamMember()->create([
            'email' => 'old@example.com',
            'phone' => '+447700900000',
        ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => 'Alex Member',
                'email' => 'old@example.com',
                'phone' => '+447700900111',
                'emergency_name' => 'Pat',
                'emergency_phone' => '+447700900222',
                'timezone' => 'Europe/Paris',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame('Alex Member', $user->name);
        $this->assertSame('+447700900111', $user->phone);
        $this->assertSame('Pat', $user->emergency_name);
        $this->assertSame('Europe/Paris', $user->timezoneName());
        $this->assertInstanceOf(Carbon::class, $user->profile_confirmed_at);
    }

    public function test_changing_email_on_the_profile_clears_verification(): void
    {
        $user = User::factory()->teamMember()->create(['email' => 'old@example.com']);

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => $user->name,
                'email' => 'new@example.com',
                'timezone' => 'Europe/London',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame('new@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
    }

    public function test_the_profile_explains_how_to_change_the_gravatar_photo(): void
    {
        $user = User::factory()->teamMember()->create([
            'email' => 'Ada@Example.COM',
        ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->assertSeeTextInOrder(['Personal details', 'Contact details', 'Emergency contact', 'Avatar'])
            ->assertSee('Your photo comes from Gravatar, using the email on this account.')
            ->assertSee('soft initials generated from your name')
            ->assertSee('Changing your email changes which Gravatar is used.')
            ->assertSee('Change on Gravatar')
            ->assertSeeHtml('fi-user-avatar')
            ->assertSeeHtml(
                str_replace('&', '&amp;', Avatars::userUrl($user)),
            )
            ->assertSeeHtml('https://gravatar.com/profile/avatars');
    }

    public function test_a_team_less_system_admin_can_open_their_details(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($admin);

        Livewire::test(EditProfile::class)
            ->assertOk()
            ->assertSee('Details')
            ->assertSee('Personal details')
            ->assertSee('Name')
            ->assertSee('Email address')
            ->assertDontSee('Privacy notice')
            ->assertDontSee('filament-panels::');
    }

    public function test_the_teams_user_menu_links_account_to_the_member_panel(): void
    {
        $manager = User::factory()->teamManager()->create();
        $teamsPanel = Filament::getPanel('teams');
        $team = $manager->getDefaultTenant($teamsPanel);
        $detailsUrl = EditProfile::getUrl(panel: 'member');

        $this->actingAs($manager);

        $this->get($teamsPanel->getUrl($team))
            ->assertOk()
            ->assertSee('Account')
            ->assertSeeHtml($detailsUrl)
            ->assertDontSee('filament-panels::');

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('Personal details')
            ->assertSee('Name')
            ->assertSee('Email address')
            ->assertSee('Save changes')
            ->assertDontSee('filament-panels::');

        $this->get(Security::getUrl(panel: 'member'))->assertOk();
    }

    public function test_the_member_user_menu_keeps_account_linked_when_help_is_present(): void
    {
        $user = User::factory()->create();
        $detailsUrl = EditProfile::getUrl(panel: 'member');

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        // Help must not use a negative sort: that places it before the theme switcher and
        // makes Account render as a non-link header (no href).
        $this->get(Dashboard::getUrl(panel: 'member'))
            ->assertOk()
            ->assertSee('Help')
            ->assertSee('Account')
            ->assertSeeHtml($detailsUrl);
    }

    public function test_the_account_pages_sit_in_the_account_sub_navigation(): void
    {
        $user = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        $this->assertFalse(Account::shouldRegisterNavigation());

        foreach ([EditProfile::class, Feeds::class, NotificationSettings::class, Security::class, YourData::class] as $page) {
            $this->assertSame(Account::class, $page::getCluster());
            $this->assertTrue($page::shouldRegisterNavigation());
        }

        $this->assertSame(url('account/details'), EditProfile::getUrl(panel: 'member'));
        $this->assertSame(url('account/security'), Security::getUrl(panel: 'member'));
        $this->assertSame(url('account/data'), YourData::getUrl(panel: 'member'));
    }

    public function test_every_account_page_renders_for_a_member(): void
    {
        $user = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        foreach ([EditProfile::class, Feeds::class, NotificationSettings::class, Security::class, YourData::class] as $page) {
            $this->get($page::getUrl(panel: 'member'))->assertOk();
        }
    }

    public function test_your_data_links_the_privacy_notice_and_offers_a_download(): void
    {
        $user = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(YourData::class)
            ->assertSee('Your data')
            ->assertSee('Privacy notice')
            ->assertSee(route('privacy'), escape: false)
            ->assertSee('Download my data')
            ->assertSee('Delete account');
    }

    public function test_the_account_cluster_opens_the_details_page(): void
    {
        $user = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        $this->get(Account::getUrl(panel: 'member'))
            ->assertRedirect(EditProfile::getUrl(panel: 'member'));
    }

    public function test_old_account_urls_redirect_to_their_new_pages(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->actingAs($user);

        $this->get('/profile')->assertRedirect('/account/details');
        $this->get('/change-password')->assertRedirect('/account/security');
        $this->get('/notification-settings')->assertRedirect('/account/notifications');
        $this->get('/feeds')->assertRedirect('/account/feeds');
    }

    public function test_a_member_can_change_their_password_on_the_security_page(): void
    {
        $user = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(Security::class)
            ->assertSee('Confirm new password')
            ->fillForm([
                'currentPassword' => 'password',
                'password' => 'new-secret-pass-1',
                'passwordConfirmation' => 'new-secret-pass-1',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('new-secret-pass-1', $user->fresh()->password));
    }

    public function test_change_password_uses_the_strict_policy_outside_local_and_testing(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        Password::defaults(fn (): Password => PasswordPolicy::rule('production'));

        $user = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(Security::class)
            ->fillForm([
                'currentPassword' => 'password',
                'password' => 'password1',
                'passwordConfirmation' => 'password1',
            ])
            ->call('save')
            ->assertHasFormErrors(['password']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_managers_cannot_set_another_persons_password(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember()->create(['name' => 'Alex Member']);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $member->id])
            ->assertSee('Only the user can change their own password.');
    }
}
