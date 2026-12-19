<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MobileBookingDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendee_can_open_mobile_booking_detail(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
            'notes' => 'Bring kit.',
        ]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSee($booking->activityTitle(), false)
            ->assertSee('Bring kit.', false)
            ->assertSee(__('Guest list'), false)
            ->assertSee($member->name, false)
            ->assertSee('<details', false)
            ->assertSee(MobileUrl::fullSite(BookingResource::viewUrl($booking->fresh(['team']))), false)
            ->assertSee('data-mobile-nav="back"', false);
    }

    public function test_outsider_cannot_open_mobile_booking_detail(): void
    {
        $member = User::factory()->teamMember()->create();
        $outsider = User::factory()->teamMember(Team::factory()->create())->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($outsider);

        $this->get(route('mobile.booking', $booking))
            ->assertForbidden();
    }

    public function test_bookings_list_links_to_mobile_detail(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
        ]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->get(route('mobile.bookings'))
            ->assertOk()
            ->assertSee(route('mobile.booking', $booking), false)
            ->assertDontSee(BookingResource::viewUrl($booking->fresh(['team'])), false);
    }
}
