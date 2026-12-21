<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Enums\PersonalDataSection;
use App\Models\Booking;
use App\Models\PersonalDataAcknowledgement;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class MobileAcknowledgementSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    private User $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->viewer = User::factory()->create();
        $this->subject = User::factory()->create(['name' => 'Lee Lead']);
    }

    public function test_guests_cannot_sync_acknowledgements(): void
    {
        $this->postJson(route('mobile.data.acknowledgements'), [])->assertUnauthorized();
    }

    public function test_offline_acknowledgement_is_stored_once_at_its_original_time(): void
    {
        $this->travelTo(Date::parse('2026-11-10 12:00:00', 'UTC'));
        $this->actingAs($this->viewer);
        $event = $this->event('2026-11-10T11:50:00Z');

        $this->sync([$event], '2026-11-10T12:00:00Z')
            ->assertOk()
            ->assertJsonPath('viewer.id', (string) $this->viewer->getKey())
            ->assertJsonPath('results.0', ['id' => $event['id'], 'status' => 'stored']);

        $this->sync([$event], '2026-11-10T12:00:00Z')
            ->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate');

        $row = PersonalDataAcknowledgement::query()->sole();
        $this->assertSame($event['id'], $row->client_event_id);
        $this->assertSame('Lee Lead', $row->subject_name);
        $this->assertSame(PersonalDataSection::EmergencyContact, $row->section);
        $this->assertTrue($row->acknowledged_at->equalTo(Date::parse('2026-11-10 11:50:00', 'UTC')));
    }

    public function test_a_late_sync_does_not_become_a_fresh_grant(): void
    {
        $this->travelTo(Date::parse('2026-11-10 12:00:00', 'UTC'));
        $this->actingAs($this->viewer);

        $this->sync([$this->event('2026-11-10T10:00:00Z')], '2026-11-10T12:00:00Z')
            ->assertJsonPath('results.0.status', 'stored');

        $this->assertFalse($this->viewer->hasAcknowledgedPersonalData($this->subject, PersonalDataSection::EmergencyContact));
    }

    public function test_a_second_genuine_acknowledgement_is_a_separate_event(): void
    {
        $this->travelTo(Date::parse('2026-11-10 12:00:00', 'UTC'));
        $this->actingAs($this->viewer);

        $this->sync([
            $this->event('2026-11-10T11:00:00Z'),
            $this->event('2026-11-10T11:45:00Z'),
        ], '2026-11-10T12:00:00Z')->assertOk();

        $this->assertSame(2, PersonalDataAcknowledgement::query()->count());
    }

    public function test_device_clock_drift_is_corrected(): void
    {
        $this->travelTo(Date::parse('2026-11-10 12:00:00', 'UTC'));
        $this->actingAs($this->viewer);

        // The phone is an hour slow.
        $this->sync([$this->event('2026-11-10T10:55:00Z')], '2026-11-10T11:00:00Z')->assertOk();

        $this->assertTrue(PersonalDataAcknowledgement::query()->sole()->acknowledged_at
            ->equalTo(Date::parse('2026-11-10 11:55:00', 'UTC')));
    }

    public function test_impossible_or_self_events_are_rejected_without_blocking_others(): void
    {
        $this->travelTo(Date::parse('2026-11-10 12:00:00', 'UTC'));
        $this->actingAs($this->viewer);
        $future = $this->event('2026-11-10T13:00:00Z');
        $self = [...$this->event('2026-11-10T11:00:00Z'), 'subject_id' => (string) $this->viewer->getKey()];
        $good = $this->event('2026-11-10T11:30:00Z');

        $this->sync([$future, $self, $good], '2026-11-10T12:00:00Z')
            ->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.1.status', 'rejected')
            ->assertJsonPath('results.2.status', 'stored');
    }

    public function test_events_from_another_viewer_on_the_device_are_refused(): void
    {
        $this->actingAs($this->viewer);

        $this->postJson(route('mobile.data.acknowledgements'), [
            'viewer_id' => (string) $this->subject->getKey(),
            'device_now' => now()->toIso8601String(),
            'events' => [$this->event(now()->toIso8601String())],
        ])->assertConflict();

        $this->assertSame(0, PersonalDataAcknowledgement::query()->count());
    }

    public function test_online_acknowledgement_is_mirrored_with_its_real_expiry(): void
    {
        $this->travelTo(Date::parse('2026-11-10 12:00:00', 'Europe/London'));
        $team = Team::factory()->create();
        $lead = User::factory()->create(['phone' => '07000111222']);
        $attendee = User::factory()->create();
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
        $this->actingAs($attendee);

        $this->get(route('mobile.booking.person', [$booking, $lead]))
            ->assertOk()
            ->assertDontSeeHtml('data-mobile-ack-mirror');

        $this->followingRedirects()
            ->post(route('mobile.booking.person.acknowledge', [$booking, $lead]), [
                'section' => PersonalDataSection::ContactDetails->value,
                'confirm' => '1',
            ])
            ->assertOk()
            ->assertSeeHtml('data-mobile-ack-mirror')
            ->assertSeeHtml('data-section="'.PersonalDataSection::ContactDetails->value.'"')
            ->assertSeeHtml('data-expires-at="'.now()->addMinutes(30)->toIso8601String().'"');
    }

    /**
     * @param  list<array<string, string>>  $events
     * @return TestResponse<Response>
     */
    private function sync(array $events, string $deviceNow): TestResponse
    {
        return $this->postJson(route('mobile.data.acknowledgements'), [
            'viewer_id' => (string) $this->viewer->getKey(),
            'device_now' => $deviceNow,
            'events' => $events,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function event(string $acknowledgedAt): array
    {
        return [
            'id' => (string) Str::uuid(),
            'booking_id' => (string) Str::ulid(),
            'subject_id' => (string) $this->subject->getKey(),
            'section' => PersonalDataSection::EmergencyContact->value,
            'acknowledged_at' => $acknowledgedAt,
        ];
    }
}
