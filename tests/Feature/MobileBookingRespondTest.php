<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class MobileBookingRespondTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendee_can_accept_from_mobile_booking_detail(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
        ]);
        $booking->attendees()->attach($member->getKey(), [
            'status' => BookingAttendeeStatus::NeedsAction->value,
        ]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml(__('Your response'))
            ->assertSeeHtml(__('Can help'));

        $this->from(route('mobile.booking', $booking))
            ->post(route('mobile.booking.respond', $booking), [
                'response' => BookingAttendeeResponse::Yes->value,
            ])
            ->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHas('status', __('Attendance updated'));

        $this->assertDatabaseHas('booking_user', [
            'booking_id' => $booking->getKey(),
            'user_id' => $member->getKey(),
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml(__('You said you can help.'))
            ->assertSeeHtml(__('Change'));
    }

    public function test_lead_must_confirm_before_stepping_down(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $lead = User::factory()->teamMember()->create();
        $team = $lead->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $booking->attendees()->attach($lead->getKey(), [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $this->actingAs($lead);

        $this->from(route('mobile.booking', $booking))
            ->post(route('mobile.booking.respond', $booking), [
                'response' => BookingAttendeeResponse::No->value,
            ])
            ->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHas('mobile_respond_confirm', BookingAttendeeResponse::No->value);

        $this->assertDatabaseHas('booking_user', [
            'booking_id' => $booking->getKey(),
            'user_id' => $lead->getKey(),
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $this->from(route('mobile.booking', $booking))
            ->post(route('mobile.booking.respond', $booking), [
                'response' => BookingAttendeeResponse::No->value,
                'confirmed' => '1',
            ])
            ->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHas('status', __('Attendance updated'));

        $this->assertDatabaseHas('booking_user', [
            'booking_id' => $booking->getKey(),
            'user_id' => $lead->getKey(),
            'status' => BookingAttendeeStatus::Declined->value,
        ]);
    }

    public function test_outsider_cannot_respond_on_mobile(): void
    {
        $member = User::factory()->teamMember()->create();
        $outsider = User::factory()->teamMember(Team::factory()->create())->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addHours(2),
        ]);
        $booking->attendees()->attach($member->getKey(), [
            'status' => BookingAttendeeStatus::NeedsAction->value,
        ]);

        $this->actingAs($outsider);

        $this->post(route('mobile.booking.respond', $booking), [
            'response' => BookingAttendeeResponse::Yes->value,
        ])->assertForbidden();
    }
}
