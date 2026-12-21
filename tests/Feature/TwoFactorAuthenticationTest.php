<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Member\Pages\Security;
use App\Models\User;
use App\Notifications\EmailAuthenticationCodeNotification;
use App\Support\OtpTokenHeader;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

final class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_factor_secrets_are_encrypted_and_hidden(): void
    {
        $user = User::factory()->teamMember()->create();
        $user->saveAppAuthenticationSecret('SECRETVALUE');
        $user->saveAppAuthenticationRecoveryCodes(['code-one', 'code-two']);

        $stored = $user->getConnection()->table('users')->where('id', $user->id)->first();

        $this->assertNotSame('SECRETVALUE', $stored->app_authentication_secret);
        $this->assertSame('SECRETVALUE', $user->fresh()->getAppAuthenticationSecret());
        $this->assertSame(['code-one', 'code-two'], $user->fresh()->getAppAuthenticationRecoveryCodes());
        $this->assertArrayNotHasKey('app_authentication_secret', $user->fresh()->toArray());
        $this->assertArrayNotHasKey('app_authentication_recovery_codes', $user->fresh()->toArray());
    }

    public function test_the_security_page_offers_two_factor_and_nudges_admins(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($admin);

        Livewire::test(Security::class)
            ->assertSee('Two-factor authentication')
            ->assertSee('You need two-factor authentication to use Admin.');
    }

    public function test_signing_in_with_email_codes_sends_a_code_before_signing_in(): void
    {
        Notification::fake();

        $user = User::factory()->teamMember()->create([
            'email' => 'member@example.test',
            'has_email_authentication' => true,
        ]);

        Filament::setCurrentPanel('member');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'member@example.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertNoRedirect();

        $this->assertGuest();
        Notification::assertSentTo($user, EmailAuthenticationCodeNotification::class);
        $this->assertNotContains(ShouldQueue::class, class_implements(EmailAuthenticationCodeNotification::class));
    }

    public function test_the_email_code_mail_shows_the_code_and_expiry(): void
    {
        $user = User::factory()->teamMember()->create();

        $html = (string) (new EmailAuthenticationCodeNotification('123456', 4))->toMail($user)->render();

        $this->assertStringContainsString('>123456</span>', $html);
        $this->assertStringContainsString('This code expires in 4 minutes.', $html);
    }

    public function test_the_email_code_carries_the_origin_bound_otp_token_header(): void
    {
        config(['app.url' => 'https://example.com']);
        $user = User::factory()->teamMember()->create();

        $user->notify(new EmailAuthenticationCodeNotification('146084', 4));

        /** @var ArrayTransport $transport */
        $transport = resolve(Factory::class)->mailer()->getSymfonyTransport();
        $sent = $transport->messages()->last()->getOriginalMessage();

        $this->assertSame('"146084"; origin="https://example.com"', $sent->getHeaders()->getHeaderBody(OtpTokenHeader::NAME));
    }

    public function test_admin_without_two_factor_must_set_it_up_when_required(): void
    {
        config(['auth.admin_requires_two_factor' => true]);

        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertRedirect(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
    }

    public function test_admin_with_two_factor_can_use_admin_when_required(): void
    {
        config(['auth.admin_requires_two_factor' => true]);

        $admin = User::factory()->systemAdmin()->create();
        $admin->saveAppAuthenticationSecret(resolve(AppAuthentication::class)->generateSecret());

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();
    }

    public function test_admin_two_factor_is_not_required_when_the_config_is_off(): void
    {
        config(['auth.admin_requires_two_factor' => false]);

        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();
    }
}
