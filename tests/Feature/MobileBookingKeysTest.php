<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Key;
use App\Models\Lock;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileBookingKeysTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_sees_attending_key_holders_and_can_open_their_person_screen(): void
    {
        [$lead, $holder, $booking] = $this->keyedSession();
        Key::factory()->heldBy($holder)->unlocks($booking->requiredLocks()->firstOrFail())->create(['name' => 'Hall key']);
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($holder->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($lead);

        $personUrl = route('mobile.booking.person', [$booking, $holder]);

        $page = $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-keys-today')
            ->assertSee(__('Key holders'))
            ->assertSee('Alice Holder')
            ->assertSee('Can help · Hall key')
            ->assertSeeHtml($personUrl)
            ->assertSeeHtml(MobileUrl::fullSite(BookingResource::viewUrl($booking->fresh(['team']))))
            ->assertDontSee(__('No key holder attending'));

        $this->assertSame(1, substr_count($page->content(), __('Open on full site')));
        $this->assertLessThan(strpos($page->content(), 'data-mobile-keys-today'), strpos($page->content(), __('Guest list')));
        $this->assertMatchesRegularExpression(
            '/<details(?=[^>]*\bdata-mobile-keys-today\b)(?![^>]*\sopen(?=[\s>]))[^>]*>/',
            $page->content(),
        );

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.keys_today.missing', false)
            ->assertJsonPath('booking.keys_today.count', 1)
            ->assertJsonPath('booking.keys_today.people.0.name', 'Alice Holder')
            ->assertJsonPath('booking.keys_today.people.0.keys_label', 'Hall key')
            ->assertJsonPath('booking.keys_today.people.0.status', BookingAttendeeStatus::Accepted->value)
            ->assertJsonPath('booking.keys_today.people.0.url', $personUrl);
    }

    public function test_lead_sees_a_warning_when_nobody_attending_holds_a_key(): void
    {
        [$lead, $holder, $booking] = $this->keyedSession();
        Key::factory()->heldBy($holder)->unlocks($booking->requiredLocks()->firstOrFail())->create();
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($holder->getKey(), ['status' => BookingAttendeeStatus::Tentative->value]);

        $this->actingAs($lead);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSee(__('Key holders'))
            ->assertSee(__('No key holder attending'))
            ->assertSee(__('Key holder'));

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.keys_today.missing', true)
            ->assertJsonPath('booking.keys_today.count', 0)
            ->assertJsonPath('booking.keys_today.people', []);
    }

    public function test_a_covering_key_counts_as_holding_a_required_key(): void
    {
        [$lead, $holder, $booking, $lock] = $this->keyedSession();
        $warden = Lock::factory()->covers($lock)->create(['name' => 'Warden key']);
        Key::factory()->heldBy($holder)->unlocks($warden)->create(['name' => 'Warden key']);
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($holder->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($lead);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.keys_today.missing', false)
            ->assertJsonPath('booking.keys_today.people.0.name', 'Alice Holder')
            ->assertJsonPath('booking.keys_today.people.0.keys_label', 'Warden key');
    }

    public function test_team_manager_sees_the_keys_line(): void
    {
        [$lead, $holder, $booking, , $team] = $this->keyedSession();
        $manager = User::factory()->teamManager($team)->create();
        Key::factory()->heldBy($holder)->unlocks($booking->requiredLocks()->firstOrFail())->create();
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($holder->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($manager);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-keys-today')
            ->assertSee('Alice Holder');
    }

    public function test_attendee_does_not_see_the_keys_line(): void
    {
        [$lead, $holder, $booking] = $this->keyedSession();
        $member = User::factory()->teamMember($booking->team)->create();
        Key::factory()->heldBy($holder)->unlocks($booking->requiredLocks()->firstOrFail())->create();
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($holder->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertDontSeeHtml('data-mobile-keys-today')
            ->assertDontSee(__('Key holders'));

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.keys_today', null);
    }

    public function test_a_guest_attendee_does_not_see_the_keys_line(): void
    {
        [$lead, $holder, $booking] = $this->keyedSession();
        $guest = User::factory()->create();
        Key::factory()->heldBy($holder)->unlocks($booking->requiredLocks()->firstOrFail())->create();
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($holder->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($guest->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($guest);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertDontSeeHtml('data-mobile-keys-today')
            ->assertDontSee(__('Key holders'));

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.keys_today', null);
    }

    public function test_a_suspended_member_cannot_read_the_keys_line(): void
    {
        [$lead, $holder, $booking] = $this->keyedSession();
        $suspended = User::factory()->teamMember($booking->team)->suspended()->create();
        Key::factory()->heldBy($holder)->unlocks($booking->requiredLocks()->firstOrFail())->create();
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($holder->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        $booking->attendees()->attach($suspended->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($suspended);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertForbidden();
    }

    public function test_keys_line_is_left_out_when_the_booking_needs_no_keys(): void
    {
        $lead = User::factory()->teamMember()->create();
        $team = $lead->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $booking->attendees()->attach($lead->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($lead);

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.keys_today', null);
    }

    /**
     * @return array{User, User, Booking, Lock, Team}
     */
    private function keyedSession(): array
    {
        $team = Team::factory()->create();
        $activity = Activity::factory()->create();
        $venue = Venue::factory()->create();
        $team->addActivity($activity);
        $team->addVenue($venue);
        $lock = Lock::factory()->requiredFor($activity, $venue)->create(['name' => 'Climbing store']);
        $lead = User::factory()->teamMember($team)->create(['name' => 'Lee Lead']);
        $holder = User::factory()->teamMember($team)->create(['name' => 'Alice Holder']);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'activity_id' => $activity->getKey(),
            'venue_id' => $venue->getKey(),
            'lead_instructor_id' => $lead->getKey(),
        ]);

        return [$lead, $holder, $booking, $lock, $team];
    }
}
