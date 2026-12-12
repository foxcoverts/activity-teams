<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MobileBookingsListTest extends TestCase
{
    use RefreshDatabase;

    public function test_rota_bookings_appear_on_the_mobile_bookings_tab(): void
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
            ->assertSee($booking->activityTitle(), false)
            ->assertSee('booking-row--attendance-accepted', false)
            ->assertSee(BookingResource::viewUrl($booking->fresh(['team'])), false)
            ->assertDontSee(__('Nothing on your rota right now.'), false);
    }

    public function test_declined_and_past_bookings_are_not_listed_on_rota(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();

        $declined = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-02 09:30:00',
            'end_at' => '2026-12-02 11:30:00',
        ]);
        $declined->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Declined->value]);

        $past = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-11-01 09:30:00',
            'end_at' => '2026-11-01 11:30:00',
        ]);
        $past->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->get(route('mobile.bookings'))
            ->assertOk()
            ->assertDontSee($declined->activityTitle(), false)
            ->assertDontSee($past->activityTitle(), false)
            ->assertSee(__('Nothing on your rota right now.'), false);
    }
}
