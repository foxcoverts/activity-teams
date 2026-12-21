<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class MobileBookingDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_read_mobile_booking_data(): void
    {
        $booking = Booking::factory()->confirmed()->create();

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertUnauthorized();
    }

    public function test_attendee_receives_booking_detail_json(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
            'notes' => 'Gate code in lead notes only.',
        ]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.id', $booking->getKey())
            ->assertJsonPath('booking.title', $booking->activityTitle())
            ->assertJsonPath('booking.url', route('mobile.booking', $booking))
            ->assertJsonPath('booking.filament_url', BookingResource::viewUrl($booking->fresh(['team'])))
            ->assertJsonPath('booking.attendance', BookingAttendeeStatus::Accepted->value)
            ->assertJsonPath('booking.own_response.sentence', __('You said you can help.'))
            ->assertJsonPath('booking.can_see_guest_list', true)
            ->assertJsonPath('booking.lead_instructor_notes_html', null);
    }

    public function test_outsider_cannot_read_mobile_booking_data(): void
    {
        $member = User::factory()->teamMember()->create();
        $outsider = User::factory()->teamMember(Team::factory()->create())->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($outsider);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertForbidden();
    }
}
