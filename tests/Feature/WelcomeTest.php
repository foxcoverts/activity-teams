<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Pages\Dashboard;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_public_climbing_welcome_page(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(__('Fox Coverts Climbing'))
            ->assertSeeHtml(__('Climbing and Abseiling sessions at Fox Coverts Campsite are run by our team of qualified climbing instructors.'))
            ->assertSee(__('Go to Team Dashboard'))
            ->assertSeeHtml(Dashboard::getUrl())
            ->assertSeeHtml('https://foxcoverts.org.uk/activities/climbing/')
            ->assertSeeHtml('favicon.ico')
            ->assertSeeHtml('icon.svg')
            ->assertSeeHtml('icon-dark.svg')
            ->assertSeeHtml('js-site-favicon')
            ->assertSeeHtml('prefers-color-scheme: dark')
            ->assertSeeHtml('apple-touch-icon.png')
            ->assertSeeHtml('site.webmanifest')
            ->assertSeeHtml('safari-pinned-tab.svg')
            ->assertDontSeeHtml('fi-simple-main');

        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
        $this->assertFileExists(public_path('icon.svg'));
        $this->assertFileExists(public_path('icon-dark.svg'));
        $this->assertFileExists(public_path('icon-maskable-512.png'));

        $iconSvg = file_get_contents(public_path('icon.svg'));
        $this->assertNotFalse($iconSvg);
        $this->assertStringContainsString('prefers-color-scheme: dark', $iconSvg);
        $this->assertStringContainsString('#7815d2', $iconSvg);

        $iconDarkSvg = file_get_contents(public_path('icon-dark.svg'));
        $this->assertNotFalse($iconDarkSvg);
        $this->assertStringContainsString('#e9d5ff', $iconDarkSvg);
    }

    public function test_guests_are_sent_to_login_from_the_member_dashboard(): void
    {
        $this->get(Dashboard::getUrl())
            ->assertRedirect('/login');
    }

    public function test_a_signed_in_member_can_open_the_dashboard(): void
    {
        $member = User::factory()->teamMember()->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $this->get(Dashboard::getUrl())
            ->assertOk()
            ->assertSee(__('Dashboard'));
    }
}
