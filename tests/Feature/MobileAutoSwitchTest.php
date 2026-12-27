<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileAutoSwitchTest extends TestCase
{
    use RefreshDatabase;

    private const string IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Mobile/15E148 Safari/604.1';

    private const string DESKTOP = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Safari/605.1.15';

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mobile.auto_switch' => true]);
        $this->member = User::factory()->teamMember()->create();
        $this->actingAs($this->member);
    }

    public function test_phone_lands_on_mobile_home_from_the_member_dashboard(): void
    {
        $this->withHeader('User-Agent', self::IPHONE)
            ->get(Dashboard::getUrl(panel: 'member'))
            ->assertRedirect('/m');
    }

    public function test_phone_opens_a_teams_booking_in_the_app(): void
    {
        $booking = Booking::factory()->forTeam($this->member->teams()->firstOrFail())->confirmed()->create();

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(BookingResource::viewUrl($booking))
            ->assertRedirect(route('mobile.booking', $booking, absolute: false));
    }

    public function test_phone_keeps_a_comment_query_when_opening_a_booking(): void
    {
        $booking = Booking::factory()->forTeam($this->member->teams()->firstOrFail())->confirmed()->create();

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(BookingResource::viewUrl($booking).'?comment=01commentulid000000000000')
            ->assertRedirect(route('mobile.booking', $booking, absolute: false).'?comment=01commentulid000000000000');
    }

    public function test_view_full_site_keeps_the_phone_on_filament(): void
    {
        $this->withHeader('User-Agent', self::IPHONE)
            ->get(route('mobile.full-site'))
            ->assertRedirect(Dashboard::getUrl(panel: 'member'));

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(Dashboard::getUrl(panel: 'member'))
            ->assertOk();
    }

    public function test_open_on_full_site_from_a_mobile_booking_stays_on_filament(): void
    {
        $booking = Booking::factory()->forTeam($this->member->teams()->firstOrFail())->confirmed()->create();
        $filament = BookingResource::viewUrl($booking);

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(MobileUrl::fullSite($filament))
            ->assertRedirect($filament);

        $this->withHeader('User-Agent', self::IPHONE)
            ->get($filament)
            ->assertOk();
    }

    public function test_unmapped_pages_desktops_and_the_flag_off_stay_on_filament(): void
    {
        $this->withHeader('User-Agent', self::IPHONE)
            ->get(route('filament.member.resources.help.index'))
            ->assertOk();

        $this->withHeader('User-Agent', self::DESKTOP)
            ->get(Dashboard::getUrl(panel: 'member'))
            ->assertOk();

        config(['mobile.auto_switch' => false]);

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(Dashboard::getUrl(panel: 'member'))
            ->assertOk();
    }
}
