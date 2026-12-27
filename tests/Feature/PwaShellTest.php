<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Member\Pages\Dashboard;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingInvitationNotification;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Tests\TestCase;

final class PwaShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_manifest_starts_at_the_mobile_client(): void
    {
        $this->assertFileDoesNotExist(public_path('site.webmanifest'), 'A static file would shadow the manifest route.');

        $response = $this->get('/site.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json');

        $this->assertSame([], $response->headers->getCookies());

        $manifest = $response->json();

        $this->assertIsArray($manifest);
        $this->assertSame(config('mobile.app_name'), $manifest['name']);
        $this->assertSame(config('mobile.app_short_name'), $manifest['short_name']);
        $this->assertSame('/m', $manifest['start_url']);
        $this->assertSame('/m', $manifest['scope']);
        $this->assertSame('/m', $manifest['id']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame(route('mobile.home', absolute: false), $manifest['start_url']);
    }

    public function test_web_manifest_names_come_from_config(): void
    {
        config([
            'mobile.app_name' => 'Fox Coverts Climbing',
            'mobile.app_short_name' => 'Climbing',
        ]);

        $this->get(route('mobile.manifest'))
            ->assertOk()
            ->assertJsonPath('name', 'Fox Coverts Climbing')
            ->assertJsonPath('short_name', 'Climbing')
            ->assertJsonPath('id', '/m');
    }

    public function test_renaming_the_app_changes_the_service_worker_version(): void
    {
        Vite::shouldReceive('manifestHash')->andReturn('build123');

        $workerUrl = function (): string {
            $html = view('partials.browser-icons', ['mobileViewerGuard' => false])->render();

            if (preg_match("/serviceWorker\.register\('([^']+)'\)/", $html, $matches) !== 1) {
                $this->fail('The service worker registration URL was not rendered.');
            }

            return $matches[1];
        };

        $original = $workerUrl();

        config(['mobile.app_short_name' => 'Climbing']);
        $renamedApp = $workerUrl();

        config(['app.name' => 'Renamed Site']);
        $renamedSite = $workerUrl();

        $this->assertStringContainsString('sw.js?v=build123-', $original);
        $this->assertNotSame($original, $renamedApp);
        $this->assertNotSame($renamedApp, $renamedSite);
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
        $this->assertFileDoesNotExist(public_path('offline.html'), 'A static file would shadow the offline route.');

        config([
            'app.name' => 'Fox Coverts Teams',
            'mobile.app_name' => 'Fox Coverts Climbing',
        ]);

        $response = $this->get('/offline.html')->assertOk();

        $this->assertSame([], $response->headers->getCookies());

        $html = (string) $response->getContent();

        $this->assertStringContainsString('Fox Coverts Climbing needs a network connection', $html);
        $this->assertStringContainsString('<title>Offline — Fox Coverts Teams</title>', $html);
        $this->assertStringNotContainsString('_token', $html);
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
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));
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
            ->assertDontSeeHtml("localStorage.getItem('mobile.viewer')")
            ->assertSeeHtml('data-count="0"')
            ->assertDontSeeHtml('unread notification');

        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_service_worker_falls_back_to_the_shell_only_for_supported_routes(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("const SHELL_URL = '/m/offline'", $worker);
        $this->assertStringContainsString('build/manifest.json', $worker);
        $this->assertStringContainsString('/^\/m\/bookings\/[^/]+\/people\/[^/]+\/?$/', $worker);
        $this->assertStringContainsString('/^\/m\/tasks\/[^/]+\/?$/', $worker);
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
