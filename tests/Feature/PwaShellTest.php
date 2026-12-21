<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Member\Pages\Dashboard;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class PwaShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_manifest_starts_at_the_mobile_client(): void
    {
        $manifestPath = public_path('site.webmanifest');

        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        $this->assertIsArray($manifest);
        $this->assertSame('/m', $manifest['start_url']);
        $this->assertSame('/m', $manifest['scope']);
        $this->assertSame('/m', $manifest['id']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame(route('mobile.home', absolute: false), $manifest['start_url']);
    }

    public function test_welcome_page_registers_the_service_worker_and_links_the_manifest(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSeeHtml('site.webmanifest')
            ->assertSeeHtml('serviceWorker')
            ->assertSeeHtml('sw.js');
    }

    public function test_offline_fallback_page_exists_for_the_service_worker(): void
    {
        $path = public_path('offline.html');

        $this->assertFileExists($path);

        $html = (string) file_get_contents($path);

        $this->assertStringContainsString('You are offline', $html);
        $this->assertStringContainsString('saved on this phone', $html);
        $this->assertStringContainsString('href="/m/bookings"', $html);
        $this->assertStringContainsString('/m/api/ok', $html);
        $this->assertStringContainsString("addEventListener('online'", $html);
        $this->assertStringContainsString('offline.html', $html);
        $this->assertStringContainsString('window.location.href', $html);
        $this->assertFileExists(public_path('sw.js'));
    }

    public function test_offline_shell_is_not_personalised(): void
    {
        $member = User::factory()->teamMember()->create(['name' => 'Priya Private']);
        $this->actingAs($member);

        $response = $this->get(route('mobile.offline'))
            ->assertOk()
            ->assertSeeHtml('data-mobile-offline-shell')
            ->assertSeeHtml('data-mobile-offline-root')
            ->assertSeeHtml('data-mobile-offline-copy')
            ->assertDontSeeHtml('data-mobile-sync')
            ->assertSeeHtml(__('I have a legitimate reason to view these details'))
            ->assertDontSeeHtml('Priya Private')
            ->assertDontSeeHtml('data-mobile-viewer')
            ->assertDontSeeHtml('_token')
            ->assertDontSeeHtml('csrf')
            ->assertDontSeeHtml("localStorage.getItem('mobile.viewer')");

        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_service_worker_falls_back_to_the_shell_only_for_supported_routes(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("const SHELL_URL = '/m/offline'", $worker);
        $this->assertStringContainsString('build/manifest.json', $worker);
        $this->assertStringContainsString('/^\/m\/bookings\/[^/]+\/people\/[^/]+\/?$/', $worker);
    }

    public function test_member_login_redirects_to_the_dashboard_not_the_public_landing(): void
    {
        $user = User::factory()->teamMember()->create([
            'email' => 'member@example.test',
        ]);

        Filament::setCurrentPanel('member');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'member@example.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect(Dashboard::getUrl());

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame(url('/'), Dashboard::getUrl());
    }

    public function test_signed_in_member_visiting_login_is_sent_to_the_dashboard(): void
    {
        $member = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $this->get('/login')
            ->assertRedirect(Dashboard::getUrl());
    }
}
