<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\BookingDebrief;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use App\Support\Avatars;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class MobileBookingDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendee_can_open_mobile_booking_detail(): void
    {
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $lead = User::factory()->teamMember($team)->create(['name' => 'Lee Lead']);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
            'notes' => 'Bring kit.',
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml($booking->activityTitle())
            ->assertSeeHtml('Bring kit.')
            ->assertSee('Lee Lead')
            ->assertSeeHtml(str_replace('&', '&amp;', Avatars::userUrl($lead, 64)))
            ->assertSeeHtml(__('Guest list'))
            ->assertSeeHtml($member->name)
            ->assertSeeHtml('<details')
            ->assertSeeHtml(MobileUrl::fullSite(BookingResource::viewUrl($booking->fresh(['team']))))
            ->assertSeeHtml('data-mobile-nav="back"');
    }

    public function test_guest_rows_label_under_18_and_parent_and_the_debrief_starts_closed(): void
    {
        $team = Team::factory()->withDebrief()->create();
        $member = User::factory()->teamMember($team)->create();
        $lead = User::factory()->teamMember($team)->create(['name' => 'Lee Completer']);
        $youngster = User::factory()->underEighteen()->teamMember($team)->create();
        $parent = User::factory()->create();
        $team->grant($parent, MembershipRole::Parent);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        foreach ([$member, $youngster, $parent] as $attendee) {
            $booking->attendees()->attach($attendee->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);
        }
        BookingDebrief::factory()->for($booking)->create(['completed_by_id' => $lead->getKey()]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml(__('Under 18'))
            ->assertSeeHtml(__('Parent'))
            ->assertSeeHtml('<details data-mobile-debrief')
            ->assertDontSeeHtml('data-mobile-debrief open')
            ->assertSeeHtml(__('Completed by'))
            ->assertSee('Lee Completer')
            ->assertSeeHtml(str_replace('&', '&amp;', Avatars::userUrl($lead, 64)));
    }

    public function test_venue_line_offers_directions_to_the_map_pin(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $venue = Venue::factory()->located()->create(['name' => 'Tower Wall', 'latitude' => 52.6362, 'longitude' => -1.133197]);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create(['venue_id' => $venue->getKey()]);
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $this->actingAs($member);

        $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->assertSeeHtml('data-mobile-directions')
            ->assertSeeHtml('href="https://www.google.com/maps/dir/?api=1&amp;destination=52.6362,-1.133197"')
            ->assertSeeHtml('maps.apple.com\/?daddr=52.6362,-1.133197')
            ->assertSeeHtml('data-directions-address="Tower Wall, ')
            ->assertSeeHtml('data-mobile-sheet="directions"');

        $this->getJson(route('mobile.data.booking', $booking))
            ->assertOk()
            ->assertJsonPath('booking.directions.waze', 'https://waze.com/ul?ll=52.6362,-1.133197&navigate=yes');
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
        $this->travelTo(Date::parse('2026-11-15 12:00:00', 'Europe/London'));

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
            ->assertSeeHtml(route('mobile.booking', $booking))
            ->assertDontSeeHtml(BookingResource::viewUrl($booking->fresh(['team'])));
    }
}
