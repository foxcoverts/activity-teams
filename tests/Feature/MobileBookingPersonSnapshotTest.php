<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\MembershipRole;
use App\Enums\PersonalDataSection;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MobileBookingPersonSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $lead;

    private User $attendee;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->lead = $this->person('Lee Lead', '07000111222', '07111111222');
        $this->attendee = $this->person('Alex Attendee', '07000333444', '07111333444');

        $this->booking = Booking::factory()->forTeam($this->team)->confirmed()->create([
            'start_at' => '2026-11-10 14:00:00',
            'end_at' => '2026-11-10 18:00:00',
            'timezone' => 'Europe/London',
            'lead_instructor_id' => $this->lead->getKey(),
        ]);
        $this->attend($this->lead);
        $this->attend($this->attendee);
    }

    public function test_attendee_warms_the_leads_emergency_contact_the_evening_before_without_online_access(): void
    {
        $this->travelTo(Carbon::parse('2026-11-09 20:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->lead]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('viewer.id', (string) $this->attendee->getKey())
            ->assertJsonPath('person.id', (string) $this->lead->getKey())
            ->assertJsonPath('person.booking_id', (string) $this->booking->getKey())
            ->assertJsonPath('person.retain_until', '2026-11-11T00:00:00+00:00')
            ->assertJsonPath('person.contact.phone.value', '07000111222')
            ->assertJsonPath('person.contact.phone.visible_from', null)
            ->assertJsonPath('person.contact.phone.visible_until', '2026-11-11T00:00:00+00:00')
            ->assertJsonPath('person.contact.emergency.phone', '07111111222')
            ->assertJsonPath('person.contact.emergency.name', 'Lee Lead contact')
            ->assertJsonPath('person.contact.emergency.visible_from', '2026-11-10T00:00:00+00:00')
            ->assertJsonPath('person.contact.emergency.visible_until', '2026-11-11T00:00:00+00:00')
            ->assertJsonMissingPath('person.contact.phone_acknowledged');

        $this->get(route('mobile.booking.person', [$this->booking, $this->lead]))
            ->assertOk()
            ->assertDontSee(__('Emergency contact'), false)
            ->assertDontSee('07111111222', false)
            ->assertDontSee('07000111222', false);

        $this->post(route('mobile.booking.person.acknowledge', [$this->booking, $this->lead]), [
            'section' => PersonalDataSection::EmergencyContact->value,
            'confirm' => '1',
        ])->assertForbidden();
    }

    public function test_lead_warms_an_emergency_only_attendee_who_cannot_be_opened_tonight(): void
    {
        $this->attendee->forceFill(['phone' => null])->save();
        $this->travelTo(Carbon::parse('2026-11-09 20:00:00', 'Europe/London'));
        $this->actingAs($this->lead);

        $row = collect($this->getJson(route('mobile.data.booking', $this->booking))
            ->assertOk()
            ->json('booking.guest_list.groups'))
            ->flatMap(fn (array $group): array => $group['people'])
            ->firstWhere('id', (string) $this->attendee->getKey());

        $this->assertIsArray($row);
        $this->assertFalse($row['can_open']);
        $this->assertTrue($row['can_warm']);
        $this->assertSame(route('mobile.data.booking.person', [$this->booking, $this->attendee]), $row['snapshot_url']);

        $this->get(route('mobile.booking.person', [$this->booking, $this->attendee]))
            ->assertForbidden();

        $this->getJson($row['snapshot_url'])
            ->assertOk()
            ->assertJsonPath('person.contact.phone', null)
            ->assertJsonPath('person.contact.emergency.phone', '07111333444')
            ->assertJsonPath('person.contact.emergency.visible_from', '2026-11-10T00:00:00+00:00');
    }

    public function test_attendee_warms_an_attending_managers_phone_but_not_their_emergency_contact(): void
    {
        $manager = $this->person('Morgan Manager', '07000555666', '07111555666', MembershipRole::Manager);
        $this->attend($manager);
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $manager]))
            ->assertOk()
            ->assertJsonPath('person.contact.phone.value', '07000555666')
            ->assertJsonPath('person.contact.emergency', null);
    }

    public function test_attending_team_manager_has_no_start_gate_but_the_same_end(): void
    {
        $manager = $this->person('Morgan Manager', '07000555666', '07111555666', MembershipRole::Manager);
        $this->attend($manager);
        $this->travelTo(Carbon::parse('2026-11-09 20:00:00', 'Europe/London'));
        $this->actingAs($manager);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->attendee]))
            ->assertOk()
            ->assertJsonPath('person.contact.emergency.visible_from', null)
            ->assertJsonPath('person.contact.emergency.visible_until', '2026-11-11T00:00:00+00:00')
            ->assertJsonPath('person.contact.is_manager', true);
    }

    public function test_bookings_beyond_tomorrow_cannot_be_warmed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-08 23:59:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->lead]))
            ->assertForbidden();
    }

    public function test_bookings_that_have_ended_cannot_be_warmed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-11 00:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->lead]))
            ->assertForbidden();
    }

    public function test_cancelled_bookings_cannot_be_warmed(): void
    {
        $this->booking->forceFill(['status' => BookingStatus::Cancelled])->save();
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->lead]))
            ->assertForbidden();
    }

    public function test_a_viewer_who_has_declined_cannot_warm(): void
    {
        $this->booking->attendees()->updateExistingPivot($this->attendee->getKey(), [
            'status' => BookingAttendeeStatus::Declined->value,
        ]);
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->lead]))
            ->assertForbidden();
    }

    public function test_suspended_people_cannot_be_warmed(): void
    {
        $this->lead->forceFill(['suspended' => true])->save();
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->lead]))
            ->assertNotFound();
    }

    public function test_attendees_cannot_warm_each_other(): void
    {
        $other = $this->person('Other Attendee', '07000999888', '07111999888');
        $this->attend($other);
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $other]))
            ->assertForbidden();
    }

    public function test_people_off_the_visible_guest_list_are_not_found(): void
    {
        $declined = $this->person('Dee Declined', '07000777888', '07111777888');
        $this->attend($declined, BookingAttendeeStatus::Declined);
        $stranger = $this->person('Sam Stranger', '07000000001', '07111000001');
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $declined]))
            ->assertNotFound();
        $this->getJson(route('mobile.data.booking.person', [$this->booking, $stranger]))
            ->assertNotFound();
    }

    public function test_outsiders_cannot_read_snapshots(): void
    {
        $outsider = User::factory()->teamMember(Team::factory()->create())->create();
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Europe/London'));
        $this->actingAs($outsider);

        $this->getJson(route('mobile.data.booking.person', [$this->booking, $this->lead]))
            ->assertForbidden();
    }

    public function test_agenda_rows_carry_the_warm_horizon_and_viewer(): void
    {
        $this->travelTo(Carbon::parse('2026-11-09 20:00:00', 'Europe/London'));
        $this->actingAs($this->attendee);

        $this->getJson(route('mobile.data.bookings'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('viewer.id', (string) $this->attendee->getKey())
            ->assertJsonPath('bookings.0.warm_from', '2026-11-09T00:00:00+00:00')
            ->assertJsonPath('bookings.0.retain_until', '2026-11-11T00:00:00+00:00')
            ->assertJsonPath('bookings.0.timezone', 'Europe/London')
            ->assertJsonPath('bookings.0.data_url', route('mobile.data.booking', $this->booking));
    }

    public function test_agenda_keeps_a_booking_still_current_in_its_own_timezone(): void
    {
        $booking = Booking::factory()->forTeam($this->team)->confirmed()->create([
            'start_at' => Carbon::parse('2026-11-10 13:00', 'America/Los_Angeles'),
            'end_at' => Carbon::parse('2026-11-10 15:30', 'America/Los_Angeles'),
            'timezone' => 'America/Los_Angeles',
        ]);
        $booking->attendees()->attach($this->attendee->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        // 01:00 UTC on 11 November is still the afternoon of 10 November in Los Angeles.
        $this->travelTo(Carbon::parse('2026-11-11 01:00:00', 'UTC'));
        $this->actingAs($this->attendee);

        $ids = collect($this->getJson(route('mobile.data.bookings'))->assertOk()->json('bookings'))->pluck('id');

        $this->assertContains($booking->getKey(), $ids);
    }

    private function person(string $name, ?string $phone, ?string $emergencyPhone, MembershipRole $role = MembershipRole::Member): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'emergency_name' => $name.' contact',
            'emergency_phone' => $emergencyPhone,
        ]);
        $this->team->grant($user, $role);

        return $user;
    }

    private function attend(User $user, BookingAttendeeStatus $status = BookingAttendeeStatus::Accepted): void
    {
        $this->booking->attendees()->attach($user->getKey(), ['status' => $status->value]);
    }
}
