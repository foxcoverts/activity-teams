<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Support\RelatedBookingList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RelatedBookingListTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_viewable_related_bookings_in_start_order(): void
    {
        $team = Team::factory()->create();
        $member = User::factory()->teamMember($team)->create();
        $later = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addHours(2),
        ]);
        $sooner = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHours(2),
        ]);
        $hidden = Booking::factory()->forTeam($team)->create([
            'status' => BookingStatus::Tentative,
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(2)->addHours(2),
        ]);
        $later->relate($sooner);
        $later->relate($hidden);

        $visible = RelatedBookingList::visibleFor($later->fresh(), $member);

        $this->assertSame([$sooner->getKey()], $visible->pluck('id')->all());
        $this->assertFalse($visible->contains(fn (Booking $booking): bool => $booking->is($hidden)));
    }

    public function test_an_attendee_sees_a_related_booking_they_are_invited_to(): void
    {
        $team = Team::factory()->create();
        $guest = User::factory()->create();
        $current = Booking::factory()->forTeam($team)->confirmed()->create();
        $related = Booking::factory()->forTeam($team)->confirmed()->create();
        $current->attendees()->attach($guest->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $related->attendees()->attach($guest->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $current->relate($related);

        $visible = RelatedBookingList::visibleFor($current->fresh(), $guest);

        $this->assertSame([$related->getKey()], $visible->pluck('id')->all());
    }
}
