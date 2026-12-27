<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\MembershipRole;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Support\BookingTimelineFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BookingTimelineFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_activities_hide_lead_needed_updates(): void
    {
        [$member, $booking] = $this->memberBooking();

        $booking->lead_needed_at = now();
        $booking->save();

        $events = BookingTimelineFilter::memberActivitiesFor($booking->fresh(), $member)
            ->pluck('event')
            ->all();

        $this->assertContains('created', $events);
        $this->assertFalse(
            BookingTimelineFilter::memberActivitiesFor($booking->fresh(), $member)
                ->contains(fn ($activity): bool => data_get($activity->attribute_changes, 'attributes.lead_needed_at') !== null
                    && count((array) data_get($activity->attribute_changes, 'attributes')) === 1),
        );
    }

    public function test_lead_notes_stay_hidden_from_a_member_and_visible_to_the_lead(): void
    {
        $team = Team::factory()->create();
        $lead = User::factory()->teamMember($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'lead_instructor_id' => $lead->getKey(),
            'requires_lead_instructor' => true,
            'lead_instructor_notes' => null,
        ]);
        $booking->lead_instructor_notes = 'Bring helmets';
        $booking->save();

        $this->assertFalse($this->showsLeadNotesChange($booking->fresh(), $member));
        $this->assertTrue($this->showsLeadNotesChange($booking->fresh(), $lead));
    }

    public function test_a_manager_sees_lead_notes_only_when_treated_like_the_lead(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $lead = User::factory()->create();
        $team->grant($lead, MembershipRole::Member);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'lead_instructor_id' => $lead->getKey(),
            'requires_lead_instructor' => true,
            'lead_instructor_notes' => null,
        ]);
        $booking->lead_instructor_notes = 'Bring helmets';
        $booking->save();

        $this->assertFalse(BookingTimelineFilter::viewerSeesLeadNotes($manager, $booking));
        $this->assertTrue(BookingTimelineFilter::viewerSeesLeadNotes($manager, $booking, managerLikeLead: true));
        $this->assertFalse($this->showsLeadNotesChange($booking->fresh(), $manager));
        $this->assertTrue($this->showsLeadNotesChange($booking->fresh(), $manager, managerLikeLead: true));
    }

    /**
     * @return array{0: User, 1: Booking}
     */
    private function memberBooking(): array
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();

        return [$member, $booking];
    }

    private function showsLeadNotesChange(Booking $booking, User $viewer, bool $managerLikeLead = false): bool
    {
        return BookingTimelineFilter::memberActivitiesFor($booking, $viewer, $managerLikeLead)
            ->contains(fn ($activity): bool => $activity->event === 'updated' && array_key_exists(
                'lead_instructor_notes',
                (array) data_get($activity->attribute_changes, 'attributes', []),
            ));
    }
}
