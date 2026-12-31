<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Lock;
use App\Models\LogbookEntry;
use App\Models\Team;
use App\Models\User;
use App\Support\BookingActionAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BookingActionAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_response_availability_requires_an_open_invite_and_policy_authorization(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $outsider = User::factory()->teamMember(Team::factory()->create())->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($member->getKey(), [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $this->assertTrue(BookingActionAvailability::respond($booking, $member));
        $this->assertFalse(BookingActionAvailability::respond($booking, $outsider));

        $booking->update(['status' => BookingStatus::Cancelled]);

        $this->assertFalse(BookingActionAvailability::respond($booking, $member));
    }

    public function test_logbook_availability_keeps_existing_entries_editable_and_only_adds_due_accepted_sessions(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $other = User::factory()->teamMember($team)->create();
        $pastBooking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->subHours(4),
            'end_at' => now()->subHours(2),
        ]);
        $pastBooking->attendees()->attach($member->getKey(), [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);
        LogbookEntry::factory()->create([
            'user_id' => $member->getKey(),
            'booking_id' => $pastBooking->getKey(),
        ]);

        $futureBooking = Booking::factory()->forTeam($team)->confirmed()->create();
        $futureBooking->attendees()->attach($member->getKey(), [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $this->assertTrue(BookingActionAvailability::logbookEntry($pastBooking, $member));
        $this->assertFalse(BookingActionAvailability::logbookEntry($pastBooking, $other));
        $this->assertFalse(BookingActionAvailability::logbookEntry($futureBooking, $member));
    }

    public function test_booking_keys_availability_requires_required_locks_and_a_lead_or_team_manager(): void
    {
        $team = Team::factory()->create();
        $lead = User::factory()->teamMember($team)->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'lead_instructor_id' => $lead->getKey(),
        ]);
        Lock::factory()->requiredFor($booking->activity_id, $booking->venue_id)->create();
        $bookingWithoutLocks = Booking::factory()->forTeam($team)->confirmed()->create();

        $this->assertTrue(BookingActionAvailability::bookingKeys($booking, $lead));
        $this->assertTrue(BookingActionAvailability::bookingKeys($booking, $manager));
        $this->assertFalse(BookingActionAvailability::bookingKeys($booking, $member));
        $this->assertFalse(BookingActionAvailability::bookingKeys($bookingWithoutLocks, $manager));
    }
}
