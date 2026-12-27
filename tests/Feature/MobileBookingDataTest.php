<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\WeatherCondition;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\BookingDebrief;
use App\Models\EquipmentSet;
use App\Models\Qualification;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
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

    public function test_attendee_receives_the_completed_debrief(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $team = Team::factory()->withDebrief()->create();
        $member = User::factory()->teamMember($team)->create();
        $lead = User::factory()->teamMember($team)->create(['name' => 'Lee Lead']);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-11-14 09:30:00',
            'end_at' => '2026-11-14 11:30:00',
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $debrief = BookingDebrief::factory()->for($booking)->create([
            'hours' => 2.5,
            'participant_count' => 12,
            'weather' => WeatherCondition::ClearSky,
            'notes' => 'Good session.',
            'completed_by_id' => $lead->getKey(),
        ]);
        $debrief->equipmentSets()->attach(EquipmentSet::factory()->forTeam($team)->create(['name' => 'Ropes A']));

        $this->actingAs($member);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.debrief.summary', __('Debrief: completed by :name, :date', ['name' => 'Lee Lead', 'date' => '15 Nov 2026']))
            ->assertJsonPath('booking.debrief.hours', '2.50')
            ->assertJsonPath('booking.debrief.participant_count', 12)
            ->assertJsonPath('booking.debrief.weather_label', WeatherCondition::ClearSky->getLabel())
            ->assertJsonPath('booking.debrief.equipment', ['Ropes A'])
            ->assertJsonPath('booking.lead_instructor_name', 'Lee Lead')
            ->assertJsonPath('booking.lead_instructor_avatar_url', Avatars::userUrl($lead, 64))
            ->assertJsonPath('booking.debrief.completed_by_name', 'Lee Lead')
            ->assertJsonPath('booking.debrief.completed_by_avatar_url', Avatars::userUrl($lead, 64))
            ->assertJsonPath('booking.debrief.completed_by_role', __('Lead instructor'));
    }

    public function test_debrief_is_left_out_when_the_team_has_debriefs_off(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        BookingDebrief::factory()->for($booking)->create();

        $this->actingAs($member);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.debrief', null);
    }

    public function test_a_manager_sees_who_is_qualified_as_the_lead_does_but_an_attendee_does_not(): void
    {
        $team = Team::factory()->create();
        $manager = User::factory()->teamManager($team)->create();
        $attendee = User::factory()->teamMember($team)->create();
        $qualified = User::factory()->teamMember($team)->create();
        $activity = Activity::factory()->withAudience(Audience::factory()->create(), [
            ['kind' => 'mountain_training', 'criteria' => ['award' => 'Climbing Wall Instructor']],
        ])->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create(['activity_id' => $activity->getKey()]);
        Qualification::factory()->forMember($qualified)->mountainTraining()->create();
        foreach ([$attendee, $qualified] as $person) {
            $booking->attendees()->attach($person->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        }

        $this->actingAs($manager)
            ->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.guest_list.show_qualified', true)
            ->assertJsonFragment(['id' => (string) $qualified->getKey(), 'qualified' => true]);

        $this->actingAs($attendee)
            ->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.guest_list.show_qualified', false);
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
