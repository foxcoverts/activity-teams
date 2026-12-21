<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class MobileBookingsDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_read_mobile_bookings_data(): void
    {
        $this->getJson(route('mobile.data.bookings'))
            ->assertUnauthorized();
    }

    public function test_rota_bookings_are_returned_as_json_for_soft_refresh(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
        ]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->getJson(route('mobile.data.bookings'))
            ->assertOk()
            ->assertJsonPath('bookings.0.id', $booking->getKey())
            ->assertJsonPath('bookings.0.title', $booking->activityTitle())
            ->assertJsonPath('bookings.0.attendance', BookingAttendeeStatus::Accepted->value)
            ->assertJsonPath('bookings.0.attendance_bar', 'booking-row--attendance-accepted')
            ->assertJsonPath('bookings.0.url', route('mobile.booking', $booking))
            ->assertJsonPath('bookings.0.filament_url', BookingResource::viewUrl($booking->fresh(['team'])))
            ->assertJsonPath('bookings.0.day_key', '2026-12-01');
    }

    public function test_bookings_page_points_pull_to_refresh_at_data_endpoint(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->get(route('mobile.bookings'))
            ->assertOk()
            ->assertSeeHtml('data-mobile-ptr-mode="bookings"')
            ->assertSeeHtml('data-mobile-bookings-url="'.route('mobile.data.bookings').'"');
    }
}
