<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Member\Pages\Security;
use App\Models\User;
use App\Notifications\AccountSecurityChangedNotification;
use App\Notifications\PasswordResetLinkNotification;
use App\Notifications\VerifyEmailAddressNotification;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

final class AccountRecoveryTest extends TestCase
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

        Livewire::test(ViewUser::class, ['record' => $member->id])
            ->callAction(TestAction::make('resetTwoFactor'))
            ->assertHasNoActionErrors();

        $member->refresh();
        $this->assertFalse($member->hasTwoFactor());
        $this->assertNull($member->getAppAuthenticationRecoveryCodes());
        $this->assertTrue(Activity::query()->where('event', 'two_factor_reset')->where('causer_id', $admin->id)->exists());
        Notification::assertSentTo($member, AccountSecurityChangedNotification::class, fn (AccountSecurityChangedNotification $notification): bool => ! $notification->twoFactorIsOn);
    }

    public function test_reset_two_factor_is_hidden_when_the_person_has_none(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $member->id])
            ->assertActionHidden(TestAction::make('resetTwoFactor'));
    }

    public function test_a_system_admin_can_send_a_password_reset_link(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember()->create();

        Notification::fake();
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $member->id])
            ->callAction(TestAction::make('sendPasswordReset'))
            ->assertHasNoActionErrors();

        Notification::assertSentTo($member, PasswordResetLinkNotification::class, fn (PasswordResetLinkNotification $notification): bool => str_contains($notification->url, '/password-reset/reset'));
        $this->assertTrue(Activity::query()->where('event', 'password_reset_link_sent')->exists());
    }

    public function test_forgot_password_sends_the_reset_link_immediately(): void
    {
        Notification::fake();
        $member = User::factory()->teamMember()->create(['email' => 'member@example.test']);

        Filament::setCurrentPanel('member');

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'member@example.test'])
            ->call('request')
            ->assertHasNoFormErrors();

        Notification::assertSentTo($member, PasswordResetLinkNotification::class);
        $this->assertNotContains(ShouldQueue::class, class_implements(PasswordResetLinkNotification::class));
        $this->assertNotContains(ShouldQueue::class, class_implements(VerifyEmailAddressNotification::class));
    }

    public function test_reset_and_verification_mail_show_a_button_without_repeating_the_link(): void
    {
        $user = User::factory()->teamMember()->create();

        $reset = new PasswordResetLinkNotification('token');
        $reset->url = 'https://example.test/reset-link';

        $verify = new VerifyEmailAddressNotification;
        $verify->url = 'https://example.test/verify-link';

        $resetHtml = (string) $reset->toMail($user)->render();
        $verifyHtml = (string) $verify->toMail($user)->render();

        $this->assertStringContainsString('Choose a new password', $resetHtml);
        $this->assertStringContainsString('This link expires in 60 minutes.', $resetHtml);
        $this->assertSame(1, substr_count($resetHtml, 'https://example.test/reset-link'));
        $this->assertStringContainsString('Confirm email address', $verifyHtml);
        $this->assertSame(1, substr_count($verifyHtml, 'https://example.test/verify-link'));
    }

    public function test_oversight_cannot_use_the_security_actions(): void
    {
        $oversight = User::factory()->oversight()->create();
        $member = User::factory()->teamMember()->create(['has_email_authentication' => true]);

        Filament::setCurrentPanel('admin');
        $this->actingAs($oversight);

        Livewire::test(ViewUser::class, ['record' => $member->id])
            ->assertActionHidden(TestAction::make('resetTwoFactor'))
            ->assertActionHidden(TestAction::make('sendPasswordReset'));
    }

    public function test_the_command_resets_two_factor_for_a_locked_out_admin(): void
    {
        $admin = User::factory()->systemAdmin()->create(['email' => 'admin@example.test']);
        $admin->saveAppAuthenticationSecret('SECRETVALUE');

        $this->mockArtisan('users:reset-two-factor', ['email' => 'admin@example.test'])
            ->assertSuccessful();

        $this->assertFalse($admin->fresh()->hasTwoFactor());
        $this->assertTrue(Activity::query()->where('event', 'two_factor_reset')->whereNull('causer_id')->exists());
    }

    public function test_the_command_fails_for_an_unknown_email(): void
    {
        $this->mockArtisan('users:reset-two-factor', ['email' => 'nobody@example.test'])
            ->assertFailed();
    }

    public function test_changing_your_password_sends_a_security_alert(): void
    {
        $user = User::factory()->teamMember()->create();

        Notification::fake();
        Filament::setCurrentPanel('member');
        $this->actingAs($user);

        Livewire::test(Security::class)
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
