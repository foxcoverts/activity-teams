<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Pages\ChangePassword;
use App\Models\User;
use App\Notifications\AccountSecurityChangedNotification;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AccountRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_system_admin_can_reset_someones_two_factor(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember()->create(['has_email_authentication' => true]);
        $member->saveAppAuthenticationSecret('SECRETVALUE');
        $member->saveAppAuthenticationRecoveryCodes(['code-one']);

        Notification::fake();
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $member->getKey()])
            ->callAction(TestAction::make('resetTwoFactor'))
            ->assertHasNoActionErrors();

        $member->refresh();
        $this->assertFalse($member->hasTwoFactor());
        $this->assertNull($member->getAppAuthenticationRecoveryCodes());
        $this->assertTrue(Activity::query()->where('event', 'two_factor_reset')->where('causer_id', $admin->getKey())->exists());
        Notification::assertSentTo($member, AccountSecurityChangedNotification::class, fn (AccountSecurityChangedNotification $notification): bool => ! $notification->twoFactorIsOn);
    }

    public function test_reset_two_factor_is_hidden_when_the_person_has_none(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $member->getKey()])
            ->assertActionHidden(TestAction::make('resetTwoFactor'));
    }

    public function test_a_system_admin_can_send_a_password_reset_link(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember()->create();

        Notification::fake();
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $member->getKey()])
            ->callAction(TestAction::make('sendPasswordReset'))
            ->assertHasNoActionErrors();

        Notification::assertSentTo($member, ResetPassword::class, fn (ResetPassword $notification): bool => str_contains((string) $notification->url, '/password-reset/reset'));
        $this->assertTrue(Activity::query()->where('event', 'password_reset_link_sent')->exists());
    }

    public function test_oversight_cannot_use_the_security_actions(): void
    {
        $oversight = User::factory()->oversight()->create();
        $member = User::factory()->teamMember()->create(['has_email_authentication' => true]);

        Filament::setCurrentPanel('admin');
        $this->actingAs($oversight);

        Livewire::test(ViewUser::class, ['record' => $member->getKey()])
            ->assertActionHidden(TestAction::make('resetTwoFactor'))
            ->assertActionHidden(TestAction::make('sendPasswordReset'));
    }

    public function test_the_command_resets_two_factor_for_a_locked_out_admin(): void
    {
        $admin = User::factory()->systemAdmin()->create(['email' => 'admin@example.test']);
        $admin->saveAppAuthenticationSecret('SECRETVALUE');

        $this->artisan('users:reset-two-factor', ['email' => 'admin@example.test'])
            ->assertSuccessful();

        $this->assertFalse($admin->fresh()->hasTwoFactor());
        $this->assertTrue(Activity::query()->where('event', 'two_factor_reset')->whereNull('causer_id')->exists());
    }

    public function test_the_command_fails_for_an_unknown_email(): void
    {
        $this->artisan('users:reset-two-factor', ['email' => 'nobody@example.test'])
            ->assertFailed();
    }

    public function test_changing_your_password_sends_a_security_alert(): void
    {
        $user = User::factory()->teamMember()->create();

        Notification::fake();
        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->fillForm([
                'currentPassword' => 'password',
                'password' => 'new-secret-pass-1',
                'passwordConfirmation' => 'new-secret-pass-1',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Notification::assertSentTo($user, AccountSecurityChangedNotification::class, fn (AccountSecurityChangedNotification $notification): bool => $notification->change === AccountSecurityChangedNotification::PASSWORD);
    }

    public function test_security_alert_mail_explains_what_to_do(): void
    {
        $user = User::factory()->teamMember()->create();

        $password = (string) (new AccountSecurityChangedNotification(AccountSecurityChangedNotification::PASSWORD))->toMail($user)->render();
        $twoFactorOff = (string) (new AccountSecurityChangedNotification(AccountSecurityChangedNotification::TWO_FACTOR, false))->toMail($user)->render();

        $this->assertStringContainsString('The password for your account was just changed.', $password);
        $this->assertStringContainsString('Two-factor authentication is now turned off for your account.', $twoFactorOff);
        $this->assertStringContainsString('reset your password straight away', $twoFactorOff);
    }
}
