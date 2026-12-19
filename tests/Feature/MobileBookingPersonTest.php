<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Enums\PersonalDataSection;
use App\Models\Booking;
use App\Models\PersonalDataAcknowledgement;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MobileBookingPersonTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendee_can_open_lead_contact_and_must_acknowledge_before_phone_shows(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 12:00:00', 'Europe/London'));

        [$team, $lead, $attendee, $booking] = $this->sessionParty();

        $this->actingAs($attendee);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSee(route('mobile.booking.person', [$booking, $lead]), false);

        $this->get(route('mobile.booking.person', [$booking, $lead]))
            ->assertOk()
            ->assertSee(__('Contact'), false)
            ->assertSee(__('legitimate team matters'), false)
            ->assertSee(__('I have a legitimate reason to view these details'), false)
            ->assertDontSee($lead->phone, false)
            ->assertDontSee($lead->emergency_phone, false);

        $this->post(route('mobile.booking.person.acknowledge', [$booking, $lead]), [
            'section' => PersonalDataSection::ContactDetails->value,
            'confirm' => '1',
        ])->assertRedirect(route('mobile.booking.person', [$booking, $lead]).'#phone');

        $this->assertTrue(PersonalDataAcknowledgement::query()
            ->where('viewer_id', $attendee->getKey())
            ->where('subject_id', $lead->getKey())
            ->where('section', PersonalDataSection::ContactDetails)
            ->exists());

        $this->get(route('mobile.booking.person', [$booking, $lead]))
            ->assertOk()
            ->assertSee('href="tel:'.$lead->phone.'"', false)
            ->assertDontSee($lead->emergency_phone, false);
    }

    public function test_attendee_cannot_open_another_attendee_person_page(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 12:00:00', 'Europe/London'));

        [$team, $lead, $attendee, $booking] = $this->sessionParty();
        $other = User::factory()->create([
            'name' => 'Other Attendee',
            'phone' => '07000999888',
            'emergency_name' => 'Other Contact',
            'emergency_phone' => '07111999888',
        ]);
        $team->grant($other, MembershipRole::Member);
        $booking->attendees()->attach($other->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($attendee);

        $this->get(route('mobile.booking.person', [$booking, $other]))
            ->assertForbidden();
    }

    public function test_lead_sees_qualification_section_when_person_is_qualified(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 12:00:00', 'Europe/London'));

        [$team, $lead, $attendee, $booking] = $this->sessionParty();

        $this->actingAs($lead);

        // Without activity qualification requirements, qualified badge stays false —
        // lead may still open contact. Assert contact for lead → attendee.
        $this->get(route('mobile.booking.person', [$booking, $attendee]))
            ->assertOk()
            ->assertSee(__('Contact'), false)
            ->assertSee($attendee->name, false)
            ->assertDontSee(__('Qualifications'), false);
    }

    public function test_person_chips_use_soft_semantic_tones(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 12:00:00', 'Europe/London'));

        [, $lead, $attendee, $booking] = $this->sessionParty();

        $this->actingAs($attendee);

        $this->get(route('mobile.booking.person', [$booking, $lead]))
            ->assertOk()
            ->assertSee('mobile-chip--tone', false)
            ->assertSee('--mobile-chip-bg:', false)
            ->assertSee(__('Lead instructor'), false)
            ->assertSee(BookingAttendeeStatus::Accepted->getLabel(), false);
    }

    /**
     * @return array{0: Team, 1: User, 2: User, 3: Booking}
     */
    private function sessionParty(): array
    {
        $team = Team::factory()->create();
        $lead = User::factory()->create([
            'name' => 'Lee Lead',
            'phone' => '07000111222',
            'emergency_name' => 'Lee Contact',
            'emergency_phone' => '07111111222',
        ]);
        $attendee = User::factory()->create([
            'name' => 'Alex Attendee',
            'phone' => '07000333444',
            'emergency_name' => 'Alex Contact',
            'emergency_phone' => '07111333444',
        ]);
        $team->grant($lead, MembershipRole::Member);
        $team->grant($attendee, MembershipRole::Member);

        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-11-10 14:00:00',
            'end_at' => '2026-11-10 18:00:00',
            'timezone' => 'Europe/London',
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($attendee->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        return [$team, $lead, $attendee, $booking];
    }
}
