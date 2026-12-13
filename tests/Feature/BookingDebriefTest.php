<?php

namespace Tests\Feature;

use App\Actions\CompleteDebriefAction;
use App\Actions\ConfirmAttendanceAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\TeamFeature;
use App\Enums\WeatherCondition;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\Bookings\RelationManagers\AttendeesRelationManager;
use App\Jobs\SendDebriefCatchUp;
use App\Mail\BookingDebriefNudgeMail;
use App\Mail\CombinedDigestMail;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\BookingDebrief;
use App\Models\EquipmentSet;
use App\Models\Team;
use App\Models\User;
use App\Support\CombinedDigest;
use App\Support\DebriefCatchUp;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class BookingDebriefTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_complete_debrief_records_fields_marks_and_kit(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        $set = EquipmentSet::factory()->forTeam($booking->team)->create(['name' => 'Ropes']);
        $set->activities()->attach($booking->activity_id);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $debrief = app(CompleteDebriefAction::class)($booking, $lead, [
            'hours' => 2.5,
            'participant_count' => 8,
            'weather' => WeatherCondition::ClearSky,
            'notes' => 'Good session',
            'equipment_set_ids' => [(string) $set->getKey()],
            'marks' => [
                (string) $member->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
            ],
        ]);

        $this->assertInstanceOf(BookingDebrief::class, $debrief);
        $this->assertSame('2.50', (string) $debrief->hours);
        $this->assertSame(8, $debrief->participant_count);
        $this->assertSame(WeatherCondition::ClearSky, $debrief->weather);
        $this->assertSame('Good session', $debrief->notes);
        $this->assertTrue($debrief->equipmentSets->contains($set));
        $this->assertTrue($booking->fresh()->attendees()->find($member)->attendance->isAttendanceConfirmed());
        $this->assertFalse($booking->fresh()->needsDebrief());
    }

    public function test_complete_debrief_confirms_tentative_booking_with_lead_when_feature_on(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, confirmed: false);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);

        app(CompleteDebriefAction::class)($booking, $lead, [
            'hours' => 2,
            'participant_count' => 0,
            'weather' => WeatherCondition::ClearSky,
            'marks' => [
                (string) $member->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
                (string) $lead->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
            ],
        ]);

        $this->assertTrue($booking->fresh()->isConfirmed());
    }

    public function test_complete_debrief_requires_session_fields(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);

        $this->expectException(ValidationException::class);

        app(CompleteDebriefAction::class)($booking, $lead, [
            'hours' => null,
            'participant_count' => null,
            'weather' => null,
            'marks' => [],
        ]);
    }

    public function test_complete_debrief_allows_zero_participant_numbers(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);

        $debrief = app(CompleteDebriefAction::class)($booking, $lead, [
            'hours' => 1.5,
            'participant_count' => 0,
            'weather' => WeatherCondition::ClearSky,
            'marks' => [],
        ]);

        $this->assertSame(0, $debrief->participant_count);
        $this->assertSame('1.50', (string) $debrief->hours);
        $this->assertSame(WeatherCondition::ClearSky, $debrief->weather);
    }

    public function test_complete_debrief_allows_null_weather(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);

        $debrief = app(CompleteDebriefAction::class)($booking, $lead, [
            'hours' => 2,
            'participant_count' => 4,
            'weather' => null,
            'marks' => [],
        ]);

        $this->assertNull($debrief->weather);
    }

    public function test_confirm_attendees_also_confirms_tentative_when_debrief_enabled(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, confirmed: false);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        app(ConfirmAttendanceAction::class)($booking, $lead, [
            (string) $member->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
        ]);

        $this->assertTrue($booking->fresh()->isConfirmed());
    }

    public function test_complete_debrief_action_is_hidden_without_feature(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = $this->pastBooking(debrief: false);

        $this->actingAs($manager);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionHidden('completeDebrief');
    }

    public function test_confirm_attendees_stays_available_while_complete_debrief_is_available(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);

        $this->actingAs($lead);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionVisible('completeDebrief');

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])->assertTableActionVisible('confirmAttendees');
    }

    public function test_confirm_attendees_remains_after_debrief_is_completed(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        BookingDebrief::factory()->create([
            'booking_id' => $booking->getKey(),
            'completed_by_id' => $lead->getKey(),
        ]);

        $this->actingAs($lead);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionHidden('completeDebrief');

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])->assertTableActionVisible('confirmAttendees');
    }

    public function test_lead_can_complete_debrief_from_view_booking(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($lead);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])->assertTableActionVisible('confirmAttendees');

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionVisible('completeDebrief')
            ->callAction('completeDebrief', data: [
                'hours' => 3,
                'participant_count' => 4,
                'weather' => WeatherCondition::ClearSky,
                'notes' => null,
                'equipment_set_ids' => [],
                'needs_confirming' => [[
                    'user_id' => (string) $member->getKey(),
                    'name' => $member->name,
                    'mark' => ConfirmAttendanceAction::MARK_CONFIRM,
                ]],
                'confirmed' => [],
            ])
            ->assertDispatched('refresh-sidebar')
            ->assertDispatched('refresh-topbar');

        $this->assertNotNull($booking->fresh()->debrief);
        $this->assertSame(4, $booking->fresh()->debrief->participant_count);
    }

    public function test_completed_by_describes_lead_manager_or_member(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->firstOrFail();
        $team->enableFeature(TeamFeature::Debrief, now()->subMonths(2));
        $team->save();

        $lead = User::factory()->teamMember($team)->create(['name' => 'Casey Lead']);
        $member = User::factory()->teamMember($team)->create(['name' => 'Morgan Member']);

        $asLead = Booking::factory()->confirmed()->create([
            'team_id' => $team->getKey(),
            'start_at' => now()->subHours(4),
            'end_at' => now()->subHours(2),
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $leadDebrief = app(CompleteDebriefAction::class)($asLead, $lead, [
            'hours' => 2,
            'participant_count' => 0,
            'weather' => WeatherCondition::ClearSky,
            'notes' => null,
            'equipment_set_ids' => [],
            'marks' => [],
        ]);
        $this->assertSame('Lead instructor', $leadDebrief->completedByRoleLabel());

        $asManager = Booking::factory()->confirmed()->create([
            'team_id' => $team->getKey(),
            'start_at' => now()->subHours(4),
            'end_at' => now()->subHours(2),
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $managerDebrief = app(CompleteDebriefAction::class)($asManager, $manager, [
            'hours' => 2,
            'participant_count' => 0,
            'weather' => WeatherCondition::ClearSky,
            'notes' => null,
            'equipment_set_ids' => [],
            'marks' => [],
        ]);
        $this->assertSame('Manager', $managerDebrief->completedByRoleLabel());

        $asMember = Booking::factory()->confirmed()->create([
            'team_id' => $team->getKey(),
            'start_at' => now()->subHours(4),
            'end_at' => now()->subHours(2),
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $memberDebrief = BookingDebrief::factory()->create([
            'booking_id' => $asMember->getKey(),
            'completed_by_id' => $member->getKey(),
            'completed_at' => now(),
            'hours' => 2,
            'participant_count' => 0,
            'weather' => WeatherCondition::ClearSky,
        ]);
        $this->assertSame('Member', $memberDebrief->completedByRoleLabel());

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $asLead->fresh()->getRouteKey()])
            ->assertSee('Casey Lead')
            ->assertSee('Lead instructor');
    }

    public function test_complete_debrief_leaves_skipped_tentative_as_maybe(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        $this->attend($booking, $member, BookingAttendeeStatus::Tentative);

        $debrief = app(CompleteDebriefAction::class)($booking, $lead, [
            'hours' => 2,
            'participant_count' => 0,
            'weather' => WeatherCondition::ClearSky,
            'marks' => [
                (string) $member->getKey() => ConfirmAttendanceAction::MARK_SKIP,
            ],
        ]);

        $this->assertInstanceOf(BookingDebrief::class, $debrief);
        $attendance = $booking->fresh()->attendees()->find($member)->attendance;
        $this->assertTrue($attendance->isTentative());
        $this->assertNull($attendance->attendance_confirmed_at);
    }

    public function test_complete_debrief_form_prefills_operating_hours_from_booking_duration(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);

        $this->actingAs($lead);

        $form = Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->mountAction('completeDebrief');

        $this->assertSame(
            round($booking->start_at->floatDiffInHours($booking->end_at), 2),
            (float) $form->get('mountedActions.0.data.hours'),
        );
    }

    public function test_complete_debrief_add_person_field_stays_hidden_until_revealed(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);

        $this->actingAs($lead);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->mountAction('completeDebrief')
            ->assertFormFieldHidden('add_user_id')
            ->assertSet('mountedActions.0.data.show_add_person', false)
            ->set('mountedActions.0.data.show_add_person', true)
            ->assertFormFieldVisible('add_user_id');
    }

    public function test_complete_debrief_can_confirm_a_walk_in_from_the_add_list(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        $walkIn = User::factory()->teamMember($booking->team)->create();
        $this->attend($booking, $walkIn, BookingAttendeeStatus::Declined);

        $this->actingAs($lead);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->callAction('completeDebrief', data: [
                'hours' => 2,
                'participant_count' => 1,
                'weather' => WeatherCondition::ClearSky,
                'notes' => null,
                'equipment_set_ids' => [],
                'needs_confirming' => [[
                    'user_id' => (string) $walkIn->getKey(),
                    'name' => $walkIn->name,
                    'mark' => ConfirmAttendanceAction::MARK_CONFIRM,
                ]],
                'confirmed' => [],
            ]);

        $attendance = $booking->fresh()->attendees()->find($walkIn)->attendance;
        $this->assertTrue($attendance->isAccepted());
        $this->assertNotNull($attendance->attendance_confirmed_at);
        $this->assertNotNull($booking->fresh()->debrief);
    }

    public function test_complete_debrief_preconfirms_people_added_from_search(): void
    {
        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        $walkIn = User::factory()->teamMember($booking->team)->create(['name' => 'Walk In']);
        $this->attend($booking, $walkIn, BookingAttendeeStatus::Declined);

        $this->actingAs($lead);

        $form = Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->mountAction('completeDebrief')
            ->set('mountedActions.0.data.show_add_person', true)
            ->set('mountedActions.0.data.add_user_id', (string) $walkIn->getKey());

        $needs = collect($form->get('mountedActions.0.data.needs_confirming') ?? [])->values();
        $added = $needs->firstWhere('user_id', (string) $walkIn->getKey());

        $this->assertNotNull($added);
        $this->assertSame(ConfirmAttendanceAction::MARK_CONFIRM, $added['mark'] ?? null);
        $this->assertNull($form->get('mountedActions.0.data.add_user_id'));
    }

    public function test_complete_debrief_form_does_not_default_unconfirmed_to_attended(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        $this->attend($booking, $member, BookingAttendeeStatus::Tentative);

        $this->actingAs($lead);

        $form = Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->mountAction('completeDebrief');

        $needs = collect($form->get('mountedActions.0.data.needs_confirming') ?? [])->values();
        $this->assertCount(1, $needs);
        $this->assertSame((string) $member->getKey(), $needs[0]['user_id']);
        $this->assertNull($needs[0]['mark'] ?? null);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->callAction('completeDebrief', data: [
                'hours' => 2,
                'participant_count' => 0,
                'weather' => WeatherCondition::ClearSky,
                'notes' => null,
                'equipment_set_ids' => [],
                'needs_confirming' => [[
                    'user_id' => (string) $member->getKey(),
                    'name' => $member->name,
                    'mark' => null,
                ]],
                'confirmed' => [],
            ]);

        $this->assertNotNull($booking->fresh()->debrief);
        $attendance = $booking->fresh()->attendees()->find($member)->attendance;
        $this->assertTrue($attendance->isTentative());
        $this->assertNull($attendance->attendance_confirmed_at);
    }

    public function test_debrief_catch_up_is_scheduled_every_fifteen_minutes_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (object $event): bool => str_contains((string) $event->description, 'SendDebriefCatchUp'));

        $this->assertNotNull($event);
        $this->assertSame('*/15 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_focused_debrief_nudge_sends_after_grace_period(): void
    {
        Mail::fake();

        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 2);

        app(DebriefCatchUp::class)->sendAll();

        Mail::assertQueued(BookingDebriefNudgeMail::class, function (BookingDebriefNudgeMail $mail) use ($booking, $lead): bool {
            return $mail->booking->is($booking)
                && $mail->lead->is($lead)
                && $mail->week === false;
        });
        $this->assertNotNull($booking->fresh()->debrief_nudged_at);
    }

    public function test_debrief_catch_up_job_sends_focused_nudge(): void
    {
        Mail::fake();

        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 2);

        app(SendDebriefCatchUp::class)->handle(app(DebriefCatchUp::class));

        Mail::assertQueued(BookingDebriefNudgeMail::class, function (BookingDebriefNudgeMail $mail) use ($booking): bool {
            return $mail->booking->is($booking) && $mail->week === false;
        });
        $this->assertNotNull($booking->fresh()->debrief_nudged_at);
    }

    public function test_debriefs_due_lists_ended_sessions_before_mail_grace(): void
    {
        Mail::fake();

        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 2);
        $booking->forceFill([
            'start_at' => now()->subMinutes(90),
            'end_at' => now()->subMinutes(30),
        ])->save();

        $this->assertTrue($booking->fresh()->needsDebrief());
        $this->assertTrue(
            app(DebriefCatchUp::class)->outstandingLedBy($lead)->contains(
                fn (Booking $row): bool => $row->is($booking),
            ),
        );
        $this->assertTrue(app(DebriefCatchUp::class)->dueFocusedNudges($lead)->isEmpty());

        app(DebriefCatchUp::class)->sendAll();

        Mail::assertNotQueued(BookingDebriefNudgeMail::class);
        $this->assertNull($booking->fresh()->debrief_nudged_at);
    }

    public function test_week_debrief_nudge_follows_initial_stamp(): void
    {
        Mail::fake();

        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 24 * 8);
        $booking->forceFill(['debrief_nudged_at' => now()->subWeek()])->save();

        app(DebriefCatchUp::class)->sendAll();

        Mail::assertQueued(BookingDebriefNudgeMail::class, function (BookingDebriefNudgeMail $mail): bool {
            return $mail->week === true;
        });
        $this->assertNotNull($booking->fresh()->debrief_week_nudged_at);
    }

    public function test_multiple_due_debriefs_send_combined_catch_up_mail(): void
    {
        Mail::fake();

        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 2);
        $other = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 3);
        $other->forceFill(['team_id' => $booking->team_id])->save();

        app(DebriefCatchUp::class)->sendAll();

        Mail::assertQueued(CombinedDigestMail::class, function (CombinedDigestMail $mail) use ($booking, $other): bool {
            return is_array($mail->debriefsDue)
                && count($mail->debriefsDue) === 2
                && in_array($booking->display_name, $mail->debriefsDue, true)
                && in_array($other->display_name, $mail->debriefsDue, true);
        });
        Mail::assertNotQueued(BookingDebriefNudgeMail::class);
        $this->assertNotNull($booking->fresh()->debrief_nudged_at);
        $this->assertNotNull($other->fresh()->debrief_nudged_at);
    }

    public function test_combined_digest_does_not_resend_after_debrief_catch_up(): void
    {
        Mail::fake();

        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 2);

        app(DebriefCatchUp::class)->sendAll();
        Mail::assertQueued(BookingDebriefNudgeMail::class, 1);

        Mail::fake();
        app(CombinedDigest::class)->send($lead);

        Mail::assertNothingQueued();
        $this->assertNotNull($booking->fresh()->debrief_nudged_at);
    }

    public function test_debrief_summary_appears_in_combined_digest_when_other_content_sends(): void
    {
        Mail::fake();

        $lead = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 2);
        $other = $this->pastBooking(lead: $lead, debrief: true, endedHoursAgo: 3);

        app(CombinedDigest::class)->send($lead);

        Mail::assertQueued(CombinedDigestMail::class, function (CombinedDigestMail $mail) use ($booking, $other): bool {
            return is_array($mail->debriefsDue)
                && count($mail->debriefsDue) === 2
                && in_array($booking->display_name, $mail->debriefsDue, true)
                && in_array($other->display_name, $mail->debriefsDue, true);
        });
        Mail::assertNotQueued(BookingDebriefNudgeMail::class);
    }

    public function test_cannot_debrief_twice(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking(lead: $lead, debrief: true);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        app(CompleteDebriefAction::class)($booking, $lead, [
            'hours' => 2,
            'participant_count' => 1,
            'weather' => WeatherCondition::ClearSky,
            'marks' => [
                (string) $member->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
            ],
        ]);

        $this->expectException(ValidationException::class);

        app(CompleteDebriefAction::class)($booking->fresh(), $lead, [
            'hours' => 2,
            'participant_count' => 1,
            'weather' => WeatherCondition::ClearSky,
            'marks' => [
                (string) $member->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
            ],
        ]);
    }

    public function test_pre_activation_bookings_are_not_outstanding_but_can_still_be_debriefed(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->first();
        assert($team !== null);

        $booking = Booking::factory()->confirmed()->create([
            'team_id' => $team->getKey(),
            'start_at' => now()->subDays(10)->setTime(9, 0),
            'end_at' => now()->subDays(10)->setTime(11, 0),
            'lead_instructor_id' => $lead->getKey(),
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $team->enableFeature(TeamFeature::Debrief, now()->subDay());
        $team->save();

        $this->assertFalse($booking->fresh()->needsDebrief());

        $this->actingAs($lead);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionVisible('completeDebrief');

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])->assertTableActionVisible('confirmAttendees');

        $this->assertTrue(
            app(DebriefCatchUp::class)->outstandingLedBy($lead)->isEmpty(),
        );
    }

    public function test_enabling_debrief_again_refreshes_activated_at(): void
    {
        $team = Team::factory()->create();
        $first = now()->subMonths(3);

        $team->enableFeature(TeamFeature::Debrief, $first);
        $team->save();

        $this->assertTrue($team->featureEnabled(TeamFeature::Debrief));
        $this->assertSame(
            $first->toIso8601String(),
            $team->fresh()->features[TeamFeature::Debrief->value]['activated_at'] ?? null,
        );

        $team->disableFeature(TeamFeature::Debrief);
        $team->save();
        $this->assertFalse($team->fresh()->featureEnabled(TeamFeature::Debrief));

        $this->travel(1)->day();
        $team = $team->fresh();
        $team->enableFeature(TeamFeature::Debrief);
        $team->save();

        $activatedAt = $team->fresh()->featureActivatedAt(TeamFeature::Debrief);
        $this->assertNotNull($activatedAt);
        $this->assertTrue($activatedAt->greaterThan($first));
    }

    private function pastBooking(
        ?User $lead = null,
        bool $debrief = true,
        bool $confirmed = true,
        int $endedHoursAgo = 2,
    ): Booking {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->first();
        assert($team !== null);

        if ($debrief) {
            $team->enableFeature(TeamFeature::Debrief, now()->subMonths(2));
            $team->save();
        }

        $factory = $confirmed
            ? Booking::factory()->confirmed()
            : Booking::factory()->state(['status' => BookingStatus::Tentative]);

        return $factory->create([
            'team_id' => $team->getKey(),
            'start_at' => now()->subHours($endedHoursAgo + 2),
            'end_at' => now()->subHours($endedHoursAgo),
            'lead_instructor_id' => $lead?->getKey(),
        ]);
    }

    private function attend(Booking $booking, User $user, BookingAttendeeStatus $status): void
    {
        $booking->attendees()->syncWithoutDetaching([
            $user->getKey() => [
                'status' => $status->value,
                'token' => BookingAttendance::generateToken(),
            ],
        ]);
    }
}
