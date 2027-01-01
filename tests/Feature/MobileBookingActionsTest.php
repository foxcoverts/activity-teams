<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\WeatherCondition;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\BookingDebrief;
use App\Models\EquipmentSet;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class MobileBookingActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_can_complete_standalone_rollcall(): void
    {
        Mail::fake();

        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $attendee = User::factory()->teamMember($team)->create();
        $booking = $this->booking($team, $lead);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);
        $this->attend($booking, $attendee, BookingAttendeeStatus::Accepted);

        $this->actingAs($lead)
            ->get(route('mobile.booking', $booking))->assertOk()->assertSeeHtml(route('mobile.booking.rollcall', $booking))->assertSeeHtml(route('mobile.booking.debrief', $booking));

        $this->get(route('mobile.booking.rollcall', $booking))
            ->assertOk()
            ->assertSeeText(__('Confirm attendees'))
            ->assertSeeText($attendee->name)
            ->assertDontSeeText(__('Attendance for :name', ['name' => $attendee->name]))
            ->assertSeeHtml('data-mobile-select-icon="confirm"')
            ->assertSeeHtml('data-mobile-select-icon="decline"')
            ->assertSeeHtml('data-mobile-select-icon="skip"')
            ->assertSeeText(__('Save attendance'));

        $this->from(route('mobile.booking.rollcall', $booking))
            ->post(route('mobile.booking.rollcall.store', $booking), [
                'intent' => 'save',
                'marks' => [
                    (string) $attendee->getKey() => 'confirm',
                ],
            ])
            ->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHas('status', __('Attendance updated'));

        $this->assertDatabaseHas('booking_user', [
            'booking_id' => $booking->getKey(),
            'user_id' => $attendee->getKey(),
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);
        $attendance = $booking->fresh()->attendees()->whereKey($attendee->getKey())->firstOrFail()->attendance;
        $this->assertInstanceOf(BookingAttendance::class, $attendance);
        $this->assertInstanceOf(Carbon::class, $attendance->attendance_confirmed_at);
    }

    public function test_rollcall_rejects_an_out_of_team_person_id(): void
    {
        $lead = User::factory()->teamMember()->create();
        $team = $lead->teams()->firstOrFail();
        $outsideMember = User::factory()->teamMember(Team::factory()->create())->create();
        $booking = $this->booking($team, $lead);

        $this->actingAs($lead)
            ->from(route('mobile.booking.rollcall', $booking))
            ->post(route('mobile.booking.rollcall.store', $booking), [
                'intent' => 'save',
                'marks' => [
                    (string) $outsideMember->getKey() => 'confirm',
                ],
            ])
            ->assertRedirect(route('mobile.booking.rollcall', $booking))
            ->assertSessionHasErrors('marks');

        $this->assertDatabaseMissing('booking_user', [
            'booking_id' => $booking->getKey(),
            'user_id' => $outsideMember->getKey(),
        ]);
    }

    public function test_only_leads_and_managers_can_open_mobile_rollcall_or_debrief(): void
    {
        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $manager = User::factory()->teamManager($team)->create();
        $booking = $this->booking($team, $lead);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($member)
            ->get(route('mobile.booking', $booking))->assertOk()->assertDontSeeHtml(route('mobile.booking.rollcall', $booking))->assertDontSeeHtml(route('mobile.booking.debrief', $booking));

        $this->get(route('mobile.booking.rollcall', $booking))->assertForbidden();
        $this->get(route('mobile.booking.debrief', $booking))->assertForbidden();

        $this->actingAs($manager)
            ->get(route('mobile.booking', $booking))->assertOk()->assertSeeHtml(route('mobile.booking.rollcall', $booking))->assertSeeHtml(route('mobile.booking.debrief', $booking));
    }

    public function test_debrief_reuses_rollcall_and_saves_fields_with_eligible_equipment(): void
    {
        Mail::fake();

        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $attendee = User::factory()->teamMember($team)->create();
        $booking = $this->booking($team, $lead);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);
        $this->attend($booking, $attendee, BookingAttendeeStatus::Accepted);

        $eligibleSet = EquipmentSet::factory()->forTeam($team)->create(['name' => 'Ropes']);
        $eligibleSet->activities()->attach($booking->activity_id);
        $wrongActivitySet = EquipmentSet::factory()->forTeam($team)->create(['name' => 'Unrelated kit']);

        $this->actingAs($lead)
            ->get(route('mobile.booking.debrief', $booking))
            ->assertOk()
            ->assertSeeText(__('Operating hours'))
            ->assertSeeText(__('Participant numbers'))
            ->assertSeeText(__('Weather'))
            ->assertSeeText(__('Notes'))
            ->assertSeeText(__('Equipment used'))
            ->assertSeeText(__('Confirm attendance'))
            ->assertSeeText($attendee->name)
            ->assertSeeHtml('data-mobile-select-icon="clear_sky"')
            ->assertSeeHtml('data-mobile-select-icon="confirm"')
            ->assertSeeText($eligibleSet->name)
            ->assertDontSeeText($wrongActivitySet->name);

        $this->post(route('mobile.booking.debrief.store', $booking), [
            'intent' => 'save',
            'hours' => '2.5',
            'participant_count' => '0',
            'weather' => WeatherCondition::ClearSky->value,
            'notes' => 'Safe session.',
            'equipment_set_ids' => [(string) $eligibleSet->getKey()],
            'marks' => [
                (string) $attendee->getKey() => 'confirm',
            ],
        ])->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHas('status', __('Debrief saved'));

        $debrief = BookingDebrief::query()->where('booking_id', $booking->getKey())->firstOrFail();
        $this->assertSame('2.50', (string) $debrief->hours);
        $this->assertSame(0, $debrief->participant_count);
        $this->assertSame(WeatherCondition::ClearSky, $debrief->weather);
        $this->assertSame('Safe session.', $debrief->notes);
        $this->assertTrue($debrief->equipmentSets->contains($eligibleSet));
        $attendance = $booking->fresh()->attendees()->whereKey($attendee->getKey())->firstOrFail()->attendance;
        $this->assertInstanceOf(BookingAttendance::class, $attendance);
        $this->assertTrue($attendance->isAttendanceConfirmed());
    }

    public function test_mobile_debrief_allows_an_unmarked_attendee(): void
    {
        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $attendee = User::factory()->teamMember($team)->create();
        $booking = $this->booking($team, $lead);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);
        $this->attend($booking, $attendee, BookingAttendeeStatus::Tentative);

        $this->actingAs($lead)
            ->post(route('mobile.booking.debrief.store', $booking), [
                'intent' => 'save',
                'hours' => '1',
                'participant_count' => '0',
                'weather' => '',
                'notes' => '',
                'marks' => [
                    (string) $attendee->getKey() => null,
                ],
            ])
            ->assertRedirect(route('mobile.booking', $booking))
            ->assertSessionHas('status', __('Debrief saved'));

        $this->assertDatabaseHas('booking_debriefs', ['booking_id' => $booking->getKey()]);
        $attendance = $booking->fresh()->attendees()->whereKey($attendee->getKey())->firstOrFail()->attendance;
        $this->assertInstanceOf(BookingAttendance::class, $attendance);
        $this->assertTrue($attendance->isTentative());
        $this->assertNull($attendance->attendance_confirmed_at);
    }

    public function test_debrief_add_attendee_flow_preserves_fields_and_marks(): void
    {
        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $attendee = User::factory()->teamMember($team)->create();
        $walkIn = User::factory()->teamMember($team)->create(['name' => 'Walk-in attendee']);
        $booking = $this->booking($team, $lead);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);
        $this->attend($booking, $attendee, BookingAttendeeStatus::Accepted);

        $this->actingAs($lead)
            ->from(route('mobile.booking.debrief', $booking))
            ->post(route('mobile.booking.debrief.store', $booking), [
                'intent' => 'add_attendee',
                'add_user_id' => (string) $walkIn->getKey(),
                'hours' => '1.5',
                'participant_count' => '4',
                'weather' => '',
                'notes' => 'Still editing.',
                'marks' => [
                    (string) $attendee->getKey() => 'skip',
                ],
            ])
            ->assertRedirect(route('mobile.booking.debrief', $booking).'#confirm-attendance');

        $this->get(route('mobile.booking.debrief', $booking))
            ->assertOk()->assertSeeText($walkIn->name)->assertSeeHtml('value="1.5"')
            ->assertSee('Still editing.');
    }

    public function test_mobile_debrief_add_attendee_does_not_require_completed_debrief_fields(): void
    {
        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $walkIn = User::factory()->teamMember($team)->create();
        $booking = $this->booking($team, $lead);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);

        $this->actingAs($lead)
            ->get(route('mobile.booking.debrief', $booking))
            ->assertOk()
            ->assertSeeHtml('formnovalidate');

        $this->post(route('mobile.booking.debrief.store', $booking), [
            'intent' => 'add_attendee',
            'add_user_id' => (string) $walkIn->getKey(),
            'hours' => '',
            'participant_count' => '',
            'weather' => '',
            'notes' => '',
        ])
            ->assertRedirect(route('mobile.booking.debrief', $booking).'#confirm-attendance');

        $this->get(route('mobile.booking.debrief', $booking))
            ->assertOk()
            ->assertSeeHtml('id="confirm-attendance" tabindex="-1"')
            ->assertSeeText($walkIn->name);
    }

    public function test_debrief_validation_and_action_availability_failures_are_reported(): void
    {
        $team = Team::factory()->withDebrief()->create();
        $lead = User::factory()->teamMember($team)->create();
        $booking = $this->booking($team, $lead);

        $this->actingAs($lead)
            ->from(route('mobile.booking.debrief', $booking))
            ->post(route('mobile.booking.debrief.store', $booking), [
                'intent' => 'save',
                'hours' => '-1',
                'participant_count' => '1',
                'weather' => '',
                'notes' => '',
                'marks' => [],
            ])
            ->assertRedirect(route('mobile.booking.debrief', $booking))
            ->assertSessionHasErrors('hours');

        BookingDebrief::factory()->for($booking)->create();

        $this->get(route('mobile.booking.debrief', $booking))->assertForbidden();
    }

    private function booking(Team $team, User $lead): Booking
    {
        return Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'lead_instructor_id' => $lead->getKey(),
        ]);
    }

    private function attend(Booking $booking, User $user, BookingAttendeeStatus $status): void
    {
        $booking->attendees()->attach($user->getKey(), [
            'status' => $status->value,
            'token' => BookingAttendance::generateToken(),
        ]);
    }
}
