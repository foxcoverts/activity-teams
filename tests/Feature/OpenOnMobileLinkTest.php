<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OpenOnMobileLinkTest extends TestCase
{
    use RefreshDatabase;

    private const string IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Mobile/15E148 Safari/604.1';

    private const string DESKTOP = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Safari/605.1.15';

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.auto_switch' => false]);
        $this->member = User::factory()->teamMember()->create();
        $this->actingAs($this->member);
    }

    public function test_phone_sees_the_mobile_equivalent_of_a_mapped_page(): void
    {
        $booking = Booking::factory()->forTeam($this->member->teams()->firstOrFail())->confirmed()->create();

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(Dashboard::getUrl(panel: 'member'))
            ->assertOk()
            ->assertSee(__('Open on mobile site'))
            ->assertSeeHtml('href="/m"');

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(BookingResource::viewUrl($booking))
            ->assertOk()
            ->assertSeeHtml('href="/m/bookings/'.$booking->getKey().'"');
    }

    public function test_no_link_on_desktop_or_on_pages_without_a_mobile_equivalent(): void
    {
        $this->withHeader('User-Agent', self::DESKTOP)
            ->get(Dashboard::getUrl(panel: 'member'))
            ->assertOk()
            ->assertDontSeeHtml('data-open-on-mobile');

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(route('filament.member.resources.help.index'))
            ->assertOk()
            ->assertDontSeeHtml('data-open-on-mobile');
    }
}
