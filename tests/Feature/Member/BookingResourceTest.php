<?php

namespace Tests\Feature\Member;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\Pages\ListBookings;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\Bookings\RelationManagers\AttendeesRelationManager;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class BookingResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
    }

    public function test_the_booking_list_is_sorted_by_start_time(): void
    {
        // Rota tab uses todayOrFuture() (end date >= today); keep both fixtures upcoming.
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $later = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-02 09:30:00',
            'end_at' => '2026-12-02 11:30:00',
        ]);
        $later->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted]);
        $sooner = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-01 09:30:00',
            'end_at' => '2026-12-01 11:30:00',
        ]);
        $sooner->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted]);

        $this->actingAs($member);

        Livewire::test(ListBookings::class)
            ->assertCanSeeTableRecords([$sooner, $later], inOrder: true)
            ->sortTable('start_at', 'desc')
            ->assertCanSeeTableRecords([$later, $sooner], inOrder: true);
    }

    public function test_the_team_filter_only_offers_the_members_teams_and_filters_bookings(): void
    {
        $team = Team::factory()->withApostropheInName("O'Connell Climbing")->create();
        $member = User::factory()->teamMember($team)->create();
        $otherTeam = Team::factory()->create();
        $mine = Booking::factory()->forTeam($team)->confirmed()->create();
        $mine->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted]);

        $this->actingAs($member);

        // Team name sits in a nested fi-badge-label; match the HTML-escaped text
        // (apostrophes become &#039; in the markup).
        $teamBadgePattern = '/badgeable-column-badge[^>]*>[\s\S]*?'.preg_quote(e($team->name), '/').'/';

        Livewire::test(ListBookings::class)
            ->assertTableFilterExists('team_id', fn ($filter): bool => array_keys($filter->getOptions()) === [$team->getKey()])
            ->tap(fn ($component): mixed => $this->assertMatchesRegularExpression($teamBadgePattern, $component->html()))
            ->filterTable('team_id', $team->getKey())
            ->tap(fn ($component): mixed => $this->assertDoesNotMatchRegularExpression($teamBadgePattern, $component->html()))
            ->assertCanSeeTableRecords([$mine]);

        $this->assertNotContains($otherTeam->getKey(), array_keys($member->teams()->pluck('teams.name', 'teams.id')->all()));
    }

    public function test_lead_instructor_notes_are_only_shown_to_the_lead_and_team_managers(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $manager = User::factory()->teamManager($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create(['lead_instructor_notes' => 'Bring the red rope']);

        Filament::setCurrentPanel('teams');
        $this->actingAs($member);
        Livewire::test(ViewBooking::class, ['record' => $booking->getKey()])
            ->assertDontSee('Lead instructor notes');

        $booking->update(['lead_instructor_id' => $member->getKey()]);
        Livewire::test(ViewBooking::class, ['record' => $booking->getKey()])
            ->assertSee('Bring the red rope');

        $booking->update(['lead_instructor_id' => null]);
        $this->actingAs($manager);
        Livewire::test(ViewBooking::class, ['record' => $booking->getKey()])
            ->assertSee('Lead instructor notes');
    }

    public function test_empty_optional_booking_fields_are_hidden_on_the_view(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'notes' => null,
            'lead_instructor_notes' => null,
        ]);
        $booking->forceFill([
            'audience_id' => null,
            'group_name' => null,
        ])->saveQuietly();

        Filament::setCurrentPanel('teams');
        $this->actingAs($manager);

        Livewire::test(ViewBooking::class, ['record' => $booking->getKey()])
            ->assertDontSeeHtml('>Audience</')
            ->assertDontSeeHtml('>Group</')
            ->assertDontSee('Lead instructor notes')
            ->assertDontSeeHtml('>Notes</');
    }

    public function test_booking_notes_render_as_markdown_on_the_view(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'notes' => "Meet at the **wall**.\n\n- Bring shoes",
            'lead_instructor_notes' => 'Gate code **1234**',
            'lead_instructor_id' => $manager->getKey(),
        ]);

        Filament::setCurrentPanel('teams');
        $this->actingAs($manager);

        Livewire::test(ViewBooking::class, ['record' => $booking->getKey()])
            ->assertSuccessful()
            ->assertSeeHtml('<strong>wall</strong>')
            ->assertSeeHtml('<li>Bring shoes</li>')
            ->assertSeeHtml('<strong>1234</strong>');
    }

    public function test_the_guest_list_refreshes_when_attendance_changes(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->forTeam($member->teams()->firstOrFail())->confirmed()->create();
        $booking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::NeedsAction->value]);

        Filament::setCurrentPanel('teams');
        $this->actingAs($member);

        $component = Livewire::test(AttendeesRelationManager::class, ['ownerRecord' => $booking, 'pageClass' => ViewBooking::class]);

        $booking->attendees()->updateExistingPivot($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $component->dispatch('booking-attendance-updated')->assertSee('Can help');
    }

    public function test_the_booking_list_shows_attendance_status(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();

        $noResponseBooking = Booking::factory()->forTeam($team)->confirmed()->create();

        $acceptedBooking = Booking::factory()->forTeam($team)->confirmed()->create();
        $acceptedBooking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Accepted->value]);

        $maybeBooking = Booking::factory()->forTeam($team)->confirmed()->create();
        $maybeBooking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Tentative->value]);

        $invitedBooking = Booking::factory()->forTeam($team)->confirmed()->create();
        $invitedBooking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::NeedsAction->value]);

        $declinedBooking = Booking::factory()->forTeam($team)->confirmed()->create();
        $declinedBooking->attendees()->attach($member->getKey(), ['status' => BookingAttendeeStatus::Declined->value]);

        $this->actingAs($member);
        Livewire::test(ListBookings::class)
            ->assertCanSeeTableRecords([$acceptedBooking, $maybeBooking])
            ->assertSeeHtml('booking-row--attendance-accepted')
            ->assertSeeHtml('booking-row--attendance-tentative')
            ->assertSeeText('Can help')
            ->set('activeTab', 'invites')
            ->assertCanSeeTableRecords([$maybeBooking, $invitedBooking])
            ->assertSeeHtml('booking-row--attendance-tentative')
            ->assertSeeHtml('booking-row--attendance-needs-action')
            ->assertSeeText('Awaiting response');
    }
}
