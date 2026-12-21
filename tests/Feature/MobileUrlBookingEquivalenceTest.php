<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\StickyFullSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class MobileUrlBookingEquivalenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_filament_booking_view_url_maps_to_mobile_and_back(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
        ]);
        $booking->attendees()->attach($member->getKey(), [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $filament = BookingResource::viewUrl($booking->fresh(['team']));
        $mobile = MobileUrl::toMobile($filament);

        $this->assertSame(route('mobile.booking', $booking, absolute: false), $mobile);
        $this->assertSame($filament, MobileUrl::toFilament($mobile));
        $this->assertSame($filament, MobileUrl::toFilament(url($mobile)));
    }

    public function test_opening_mobile_clears_sticky_full_site(): void
    {
        $member = User::factory()->teamMember()->create();

        StickyFullSite::enable();
        $this->assertTrue(StickyFullSite::enabled());

        $this->actingAs($member)
            ->get(route('mobile.bookings'))
            ->assertOk();

        $this->assertFalse(StickyFullSite::enabled());
    }

    public function test_auto_switch_defaults_to_off(): void
    {
        $this->assertFalse(config('mobile.auto_switch'));
    }

    public function test_same_origin_absolute_filament_url_maps_and_external_does_not(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $path = '/teams/'.$team->slug.'/bookings/'.$booking->getKey();

        $this->assertSame(
            '/m/bookings/'.$booking->getKey(),
            MobileUrl::toMobile(url($path)),
        );
        $this->assertNull(MobileUrl::toMobile('https://example.com'.$path));
    }
}
