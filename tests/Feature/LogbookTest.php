<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\MailChannel;
use App\Enums\MembershipRole;
use App\Enums\WeatherCondition;
use App\Filament\Bookings\LogbookEntryAction;
use App\Filament\Member\Pages\Logbook as LogbookPage;
use App\Filament\Navigation\CrossPanelLinks;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Mail\BookingLogbookNudgeMail;
use App\Mail\CombinedDigestMail;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\BookingDebrief;
use App\Models\LogbookEntry;
use App\Models\Team;
use App\Models\User;
use App\Support\BookingWhen;
use App\Support\CombinedDigest;
use App\Support\Logbook;
use App\Support\MailPreference;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class LogbookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
    }

    public function test_outstanding_includes_accepted_due_sessions_only(): void
    {
        $member = User::factory()->teamMember()->create();
        $accepted = $this->pastBooking();
        $tentative = $this->pastBooking();
        $ignored = $this->pastBooking();
        $withEntry = $this->pastBooking();
        $future = $this->futureBooking();
        $cancelled = $this->cancelledBooking();

        $this->attend($accepted, $member, BookingAttendeeStatus::Accepted);
        $this->attend($tentative, $member, BookingAttendeeStatus::Tentative);
        $this->attend($ignored, $member, BookingAttendeeStatus::Accepted);
        $this->attend($withEntry, $member, BookingAttendeeStatus::Accepted);
        $this->attend($future, $member, BookingAttendeeStatus::Accepted);
        $this->attend($cancelled, $member, BookingAttendeeStatus::Accepted);

        $ignored->attendees()->syncWithoutDetaching([
            $member->id => ['logbook_ignored_at' => now()],
        ]);

        LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $withEntry->id,
        ]);

        $outstanding = resolve(Logbook::class)->outstanding($member);

        $this->assertTrue($outstanding->contains(fn (Booking $booking): bool => $booking->is($accepted)));
        $this->assertFalse($outstanding->contains(fn (Booking $booking): bool => $booking->is($tentative)));
        $this->assertFalse($outstanding->contains(fn (Booking $booking): bool => $booking->is($ignored)));
        $this->assertFalse($outstanding->contains(fn (Booking $booking): bool => $booking->is($withEntry)));
        $this->assertFalse($outstanding->contains(fn (Booking $booking): bool => $booking->is($future)));
        $this->assertFalse($outstanding->contains(fn (Booking $booking): bool => $booking->is($cancelled)));
    }

    public function test_backfill_creates_empty_entries_that_are_not_outstanding(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->assertTrue(resolve(Logbook::class)->outstanding($member)->contains(
            fn (Booking $candidate): bool => $candidate->is($booking),
        ));

        $migration = require database_path('migrations/2026_11_14_115448_create_logbook_entries_for_existing_accepted_attendance.php');
        $migration->up();

        $this->assertDatabaseHas('logbook_entries', [
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'hours' => null,
            'notes' => null,
        ]);
        $this->assertTrue(resolve(Logbook::class)->outstanding($member)->isEmpty());
    }

    public function test_add_prefills_from_debrief_without_notes(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        BookingDebrief::factory()->create([
            'booking_id' => $booking->id,
            'hours' => 3.5,
            'participant_count' => 12,
            'weather' => WeatherCondition::Cloudy,
            'notes' => 'Lead debrief notes',
            'completed_by_id' => $member->id,
        ]);

        $entry = resolve(Logbook::class)->add($member, $booking);

        $this->assertSame('3.50', (string) $entry->hours);
        $this->assertSame(12, $entry->participant_count);
        $this->assertSame('Cloudy', $entry->weather);
        $this->assertNull($entry->notes);
    }

    public function test_add_guesses_hours_from_booking_when_no_debrief(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $entry = resolve(Logbook::class)->add($member, $booking);

        $this->assertEqualsWithDelta(2.0, (float) $entry->hours, 0.001);
        $this->assertSame('Instructor', LogbookEntryAction::externalFormState()['role']);
        $this->assertSame(now()->toDateString(), LogbookEntryAction::externalFormState()['occurred_on']);
        $this->assertNull($entry->participant_count);
        $this->assertNull($entry->weather);
        $this->assertNull($entry->notes);
    }

    public function test_copy_from_debrief_leaves_personal_notes(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        BookingDebrief::factory()->create([
            'booking_id' => $booking->id,
            'hours' => 4,
            'participant_count' => 6,
            'weather' => WeatherCondition::ClearSky,
            'notes' => 'Debrief only',
            'completed_by_id' => $member->id,
        ]);

        $entry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'hours' => 1,
            'participant_count' => 1,
            'weather' => 'Wet',
            'notes' => 'My personal notes',
        ]);

        resolve(Logbook::class)->copyFromDebrief($member, $entry->fresh());

        $entry->refresh();
        $this->assertSame('4.00', (string) $entry->hours);
        $this->assertSame(6, $entry->participant_count);
        $this->assertSame('Clear sky', $entry->weather);
        $this->assertSame('My personal notes', $entry->notes);
    }

    public function test_ignore_removes_from_outstanding_without_changing_status(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        resolve(Logbook::class)->ignore($member, $booking);

        $attendance = $booking->fresh()->attendees()->findOrFail($member->id)->attendance;
        $this->assertTrue($attendance->isAccepted());
        $this->assertInstanceOf(Carbon::class, $attendance->logbook_ignored_at);
        $this->assertTrue(resolve(Logbook::class)->outstanding($member)->isEmpty());
        $this->assertTrue(resolve(Logbook::class)->canAdd($member, $booking->fresh()));
    }

    public function test_ignoring_an_outstanding_session_refreshes_the_nav_badge(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        $this->assertSame('1', LogbookPage::getNavigationBadge());

        Livewire::test(LogbookPage::class)
            ->callAction('ignore', arguments: ['booking' => (string) $booking->id])
            ->assertNotified(__('Removed from outstanding'))
            ->assertDispatched('refresh-sidebar')
            ->assertDispatched('refresh-topbar');

        $this->assertNull(LogbookPage::getNavigationBadge());
    }

    public function test_remove_deletes_entry_and_ignores_so_it_stays_off_outstanding(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = $this->pastBooking($team);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $entry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'notes' => 'Remove me',
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        Livewire::test(LogbookPage::class)
            ->assertCanSeeTableRecords([$entry])
            ->callTableAction('delete', $entry)
            ->assertNotified(__('Removed'));

        $this->assertDatabaseMissing('logbook_entries', ['id' => $entry->id]);

        $attendance = $booking->fresh()->attendees()->findOrFail($member->id)->attendance;
        $this->assertTrue($attendance->isAccepted());
        $this->assertInstanceOf(Carbon::class, $attendance->logbook_ignored_at);
        $this->assertTrue(resolve(Logbook::class)->outstanding($member)->isEmpty());
        $this->assertTrue(resolve(Logbook::class)->canAdd($member, $booking->fresh()));
    }

    public function test_decline_from_candidate_updates_attendance_when_booking_accepts_invites(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->futureBooking();
        $booking->forceFill([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ])->save();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->assertTrue(resolve(Logbook::class)->canDecline($booking->fresh()));

        resolve(Logbook::class)->decline($member, $booking->fresh());

        $this->assertTrue(
            $booking->fresh()->attendees()->findOrFail($member->id)->attendance->isDeclined(),
        );
        $this->assertTrue(resolve(Logbook::class)->outstanding($member)->isEmpty());
    }

    public function test_pdf_export_is_print_friendly(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'hours' => 2,
            'notes' => 'PDF notes',
        ]);

        $this->actingAs($member)
            ->get(route('member.logbook.export'))
            ->assertOk()
            ->assertSeeHtml(__('Personal logbook'))
            ->assertSeeHtml('PDF notes')
            ->assertSeeHtml(__('Print / Save as PDF'));
    }

    public function test_saved_log_filters_narrow_table_and_pdf_export_query(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();

        $climbing = Activity::factory()->create(['name' => 'Logbook Climbing']);
        $abseiling = Activity::factory()->create(['name' => 'Logbook Abseiling']);
        $hiking = Activity::factory()->create(['name' => 'Logbook Hiking']);
        $team->addActivity($climbing);
        $team->addActivity($abseiling);
        $team->addActivity($hiking);

        $climbingBooking = Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'activity_id' => $climbing->id,
            'start_at' => now()->subDays(3)->setTime(10, 0),
            'end_at' => now()->subDays(3)->setTime(12, 0),
        ]);
        $abseilingBooking = Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'activity_id' => $abseiling->id,
            'start_at' => now()->subDays(2)->setTime(10, 0),
            'end_at' => now()->subDays(2)->setTime(12, 0),
        ]);
        $hikingBooking = Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'activity_id' => $hiking->id,
            'start_at' => now()->subMonths(2)->setTime(10, 0),
            'end_at' => now()->subMonths(2)->setTime(12, 0),
        ]);

        $this->attend($climbingBooking, $member, BookingAttendeeStatus::Accepted);
        $this->attend($abseilingBooking, $member, BookingAttendeeStatus::Accepted);
        $this->attend($hikingBooking, $member, BookingAttendeeStatus::Accepted);

        $climbingEntry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $climbingBooking->id,
            'notes' => 'Keep climbing',
        ]);
        $abseilingEntry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $abseilingBooking->id,
            'notes' => 'Keep abseiling',
        ]);
        $hikingEntry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $hikingBooking->id,
            'notes' => 'Drop hiking',
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        Livewire::test(LogbookPage::class)
            ->assertCanSeeTableRecords([$climbingEntry, $abseilingEntry, $hikingEntry])
            ->filterTable('activity', [$climbing->name, $abseiling->name])
            ->assertCanSeeTableRecords([$climbingEntry, $abseilingEntry])
            ->assertCanNotSeeTableRecords([$hikingEntry])
            ->filterTable('schedule', [
                'from' => now()->subDays(7)->toDateString(),
                'to' => now()->toDateString(),
            ])
            ->assertCanSeeTableRecords([$climbingEntry, $abseilingEntry])
            ->assertCanNotSeeTableRecords([$hikingEntry]);

        $this->actingAs($member)
            ->get(route('member.logbook.export', [
                'activity' => [$climbing->name, $abseiling->name],
                'from' => now()->subDays(7)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSeeHtml('Keep climbing')
            ->assertSeeHtml('Keep abseiling')
            ->assertDontSee('Drop hiking');

        $this->actingAs($member)
            ->get(route('member.logbook.export', [
                'from' => now()->toDateString(),
                'to' => now()->subDay()->toDateString(),
            ]))
            ->assertSessionHasErrors(['to']);
    }

    public function test_pref_off_skips_logbook_nudge(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->assertFalse(MailPreference::allows($member, MailChannel::BookingsLogbook));

        resolve(CombinedDigest::class)->send($member);

        Mail::assertNothingQueued();
        $this->assertNull(
            $booking->fresh()->attendees()->findOrFail($member->id)->attendance->logbook_nudged_at,
        );
    }

    public function test_pref_on_focused_logbook_nudge_stamps(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create([
            'mail_preferences' => [
                MailChannel::BookingsLogbook->value => true,
            ],
        ]);
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        resolve(CombinedDigest::class)->send($member);

        Mail::assertQueued(BookingLogbookNudgeMail::class, fn (BookingLogbookNudgeMail $mail): bool => $mail->booking->is($booking) && $mail->member->is($member));
        $this->assertInstanceOf(
            Carbon::class,
            $booking->fresh()->attendees()->findOrFail($member->id)->attendance->logbook_nudged_at,
        );
    }

    public function test_multiple_logbook_items_use_combined_digest(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create([
            'mail_preferences' => [
                MailChannel::BookingsLogbook->value => true,
            ],
        ]);
        $first = $this->pastBooking();
        $second = $this->pastBooking();
        $this->attend($first, $member, BookingAttendeeStatus::Accepted);
        $this->attend($second, $member, BookingAttendeeStatus::Accepted);

        resolve(CombinedDigest::class)->send($member);

        Mail::assertQueued(CombinedDigestMail::class, fn (CombinedDigestMail $mail): bool => is_array($mail->logbookDue)
            && count($mail->logbookDue) === 2
            && in_array($first->display_name, $mail->logbookDue, true)
            && in_array($second->display_name, $mail->logbookDue, true));
        Mail::assertNotQueued(BookingLogbookNudgeMail::class);
    }

    public function test_member_page_lists_outstanding_and_saved(): void
    {
        $member = User::factory()->teamMember()->create();
        $outstanding = $this->pastBooking();
        $saved = $this->pastBooking();
        $this->attend($outstanding, $member, BookingAttendeeStatus::Accepted);
        $this->attend($saved, $member, BookingAttendeeStatus::Accepted);

        LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $saved->id,
            'notes' => 'Saved row',
        ]);

        $this->actingAs($member);

        Livewire::test(LogbookPage::class)
            ->assertSee($outstanding->activityTitle())
            ->assertSee($saved->activityTitle())
            ->assertSee(__('Outstanding'))
            ->assertSee(__('Saved log'));
    }

    public function test_export_choices_live_in_an_export_action_group(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $export = collect(Livewire::test(LogbookPage::class)->instance()->getCachedHeaderActions())
            ->first(fn (mixed $action): bool => $action instanceof ActionGroup
                && $action->getLabel() === __('Export'));

        $this->assertInstanceOf(ActionGroup::class, $export);
        $this->assertSame(
            [__('CSV'), __('PDF')],
            collect($export->getActions())
                ->map(fn (Action|ActionGroup $action): string => $this->renderedText($action->getLabel()))
                ->all(),
        );
    }

    public function test_saved_log_row_opens_a_view_modal_with_edit(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $entry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'role' => 'Instructor',
            'hours' => 2.5,
            'notes' => 'View me',
        ]);

        $this->actingAs($member);

        Livewire::test(LogbookPage::class)
            ->assertTableActionExists('view')
            ->assertTableActionExists('edit')
            ->assertTableActionExists(['view', 'edit'])
            ->mountTableAction('view', $entry)
            ->assertSchemaStateSet([
                'role' => 'Instructor',
                'hours' => 2.5,
                'notes' => 'View me',
            ])
            ->mountAction('edit')
            ->assertSchemaStateSet([
                'role' => 'Instructor',
                'hours' => 2.5,
                'notes' => 'View me',
            ]);
    }

    public function test_booking_view_does_not_offer_logbook_for_cancelled_booking(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = $this->cancelledBooking($team);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionHidden('logbook');
    }

    public function test_a_booking_cancelled_while_the_add_form_is_open_cannot_be_logged(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking($member->teams()->firstOrFail());
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);
        $this->actingAs($member);

        $page = Livewire::test(LogbookPage::class)
            ->mountAction('add', arguments: ['booking' => $booking->id])
            ->assertActionMounted('add');

        $booking->update(['status' => BookingStatus::Cancelled]);

        $page->callMountedAction()
            ->assertNotified(__('Cancelled bookings cannot be added to your logbook.'));

        $this->assertDatabaseMissing('logbook_entries', [
            'user_id' => $member->id,
            'booking_id' => $booking->id,
        ]);
    }

    public function test_booking_view_offers_add_or_edit_logbook_for_accepted_member(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = $this->pastBooking($team);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $summary = LogbookEntryAction::sessionSectionForBooking($booking);
        $schema = LogbookEntryAction::schema($booking);

        $this->assertSame(__('Session'), $summary->getHeading());
        $viewBooking = $summary->getHeaderActions()[0];
        $this->assertInstanceOf(Action::class, $viewBooking);
        $this->assertSame(__('View booking'), $viewBooking->getLabel());
        $this->assertNotEmpty($viewBooking->getUrl());
        $this->assertCount(2, $schema);
        $this->assertSame(__('Session'), $schema[0]->getHeading());
        $this->assertSame(__('Details'), $schema[1]->getHeading());
        $this->assertNotSame('—', BookingWhen::format($booking));

        $external = LogbookEntryAction::externalSchema($member);
        $this->assertCount(2, $external);
        $this->assertSame(__('Session'), $external[0]->getHeading());
        $this->assertSame(__('Details'), $external[1]->getHeading());

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionVisible('logbook')
            ->assertActionHasLabel('logbook', __('Add to logbook'))
            ->callAction('logbook', data: [
                'hours' => 2,
                'notes' => 'From booking',
            ]);

        $this->assertDatabaseHas('logbook_entries', [
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'notes' => 'From booking',
        ]);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionVisible('logbook')
            ->assertActionHasLabel('logbook', __('Edit logbook'));
    }

    public function test_booking_view_hides_logbook_for_tentative_attendance(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = $this->pastBooking($team);
        $this->attend($booking, $member, BookingAttendeeStatus::Tentative);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionHidden('logbook');
    }

    public function test_copy_from_debrief_updates_mounted_form_without_saving(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = $this->pastBooking($team);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        BookingDebrief::factory()->create([
            'booking_id' => $booking->id,
            'hours' => 4,
            'participant_count' => 6,
            'weather' => WeatherCondition::ClearSky,
            'notes' => 'Debrief only',
            'completed_by_id' => $member->id,
        ]);

        $entry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'hours' => 1,
            'participant_count' => 1,
            'weather' => 'Wet',
            'notes' => 'My personal notes',
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertActionVisible(['logbook', 'copyFromDebrief'])
            ->mountAction('logbook')
            ->assertSchemaStateSet([
                'hours' => 1.0,
                'participant_count' => 1,
                'weather' => 'Wet',
                'notes' => 'My personal notes',
            ])
            ->mountAction('copyFromDebrief')
            ->assertSchemaStateSet([
                'hours' => 4.0,
                'participant_count' => 6,
                'weather' => 'Clear sky',
                'notes' => 'My personal notes',
            ])
            ->assertNotified(__('Copied hours, participants, and weather from the debrief.'));

        $entry->refresh();
        $this->assertSame('1.00', (string) $entry->hours);
        $this->assertSame(1, $entry->participant_count);
        $this->assertSame('Wet', $entry->weather);
        $this->assertSame('My personal notes', $entry->notes);
    }

    public function test_external_session_can_be_added_edited_exported_and_removed(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $activity = Activity::factory()->create(['name' => 'External Sport']);
        $team->addActivity($activity);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        Livewire::test(LogbookPage::class)
            ->callAction('addSession', data: [
                'occurred_on' => now()->subDay()->toDateString(),
                'start_time' => '10:30',
                'activity_label' => 'External Sport',
                'venue_name' => 'Stanage Popular',
                'role' => 'Instructor',
                'hours' => 3,
                'participant_count' => 4,
                'weather' => 'Clear',
                'notes' => 'External notes',
            ])
            ->assertNotified(__('Added to logbook'));

        $entry = LogbookEntry::query()->where('user_id', $member->id)->sole();
        $this->assertNull($entry->booking_id);
        $this->assertSame('External Sport', $entry->activity_label);
        $this->assertSame('Stanage Popular', $entry->venue_name);
        $this->assertSame('Instructor', $entry->role);
        $this->assertSame('10:30:00', substr((string) $entry->start_time, 0, 8));

        Livewire::test(LogbookPage::class)
            ->assertCanSeeTableRecords([$entry])
            ->callTableAction('edit', $entry, data: [
                'occurred_on' => $entry->occurred_on?->toDateString(),
                'start_time' => '11:00',
                'activity_label' => 'External Sport',
                'venue_name' => 'Stanage Popular',
                'role' => 'Supervisor',
                'hours' => 3.5,
                'participant_count' => 4,
                'weather' => 'Clear',
                'notes' => 'Updated external',
            ])
            ->assertNotified(__('Logbook entry saved'));

        $entry->refresh();
        $this->assertSame('Supervisor', $entry->role);
        $this->assertSame('Updated external', $entry->notes);

        $row = resolve(Logbook::class)->exportRow($entry);
        $this->assertSame('External Sport', $row[3]);
        $this->assertSame('Stanage Popular', $row[4]);
        $this->assertSame('Supervisor', $row[5]);

        $this->actingAs($member)
            ->get(route('member.logbook.export'))
            ->assertOk()
            ->assertSeeHtml('Updated external')
            ->assertSeeHtml('Supervisor');

        Livewire::test(LogbookPage::class)
            ->callTableAction('delete', $entry)
            ->assertNotified(__('Removed'));

        $this->assertDatabaseMissing('logbook_entries', ['id' => $entry->id]);
    }

    public function test_external_session_rejects_a_future_date(): void
    {
        $member = User::factory()->teamMember()->create();

        try {
            resolve(Logbook::class)->addExternal($member, [
                'occurred_on' => now()->addDay()->toDateString(),
                'activity_label' => 'Trad Climbing',
                'venue_name' => 'Stanage',
            ]);
            $this->fail('Expected a validation exception for a future session date.');
        } catch (ValidationException $validationException) {
            $this->assertSame(
                __('Logbook sessions cannot be dated in the future.'),
                $validationException->errors()['occurred_on'][0] ?? null,
            );
        }

        $this->assertSame(0, LogbookEntry::query()->where('user_id', $member->id)->count());
    }

    public function test_booking_linked_add_stores_role_and_snapshot_fields(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $entry = resolve(Logbook::class)->add($member, $booking, [
            'role' => 'Assistant',
            'hours' => 2,
        ], prefillFromDebrief: false);

        $this->assertSame('Assistant', $entry->role);
        $this->assertInstanceOf(Carbon::class, $entry->occurred_on);
        $this->assertNotNull($entry->start_time);
        $this->assertSame($booking->activityTitle(), $entry->activity_label);
        $this->assertSame($booking->venue?->name, $entry->venue_name);
    }

    public function test_deleting_booking_snapshots_logbook_entry_instead_of_cascading(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->firstOrFail();
        $member = User::factory()->teamMember($team)->create();

        $booking = Booking::factory()->cancelled()->create([
            'team_id' => $team->id,
            'start_at' => now()->subDays(2)->setTime(9, 15),
            'end_at' => now()->subDays(2)->setTime(12, 0),
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $entry = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'hours' => 2.5,
            'notes' => 'Keep after delete',
            'role' => 'Instructor',
        ]);

        $expectedActivity = $booking->activityTitle();
        $expectedVenue = $booking->venue?->name;
        $timezone = $booking->timezone ?? config('app.timezone');
        $expectedDate = $booking->start_at->copy()->timezone($timezone)->toDateString();
        $expectedTime = $booking->start_at->copy()->timezone($timezone)->format('H:i:s');

        $bookingId = $booking->id;
        $booking->delete();

        $entry->refresh();
        $this->assertNull($entry->booking_id);
        $this->assertDatabaseMissing('bookings', ['id' => $bookingId]);
        $this->assertSame($expectedDate, $entry->occurred_on?->toDateString());
        $this->assertSame($expectedTime, substr((string) $entry->start_time, 0, 8));
        $this->assertSame($expectedActivity, $entry->activity_label);
        $this->assertSame($expectedVenue, $entry->venue_name);
        $this->assertSame('Instructor', $entry->role);
        $this->assertSame('Keep after delete', $entry->notes);
        $this->assertSame('2.50', (string) $entry->hours);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        Livewire::test(LogbookPage::class)
            ->assertCanSeeTableRecords([$entry])
            ->assertSee($expectedActivity)
            ->assertSee($expectedVenue, false);

        $row = resolve(Logbook::class)->exportRow($entry);
        $this->assertSame($expectedActivity, $row[3]);
        $this->assertSame($expectedVenue, $row[4]);
        $this->assertSame('Instructor', $row[5]);
        $this->assertSame('Keep after delete', $row[8]);
    }

    public function test_filters_include_external_sessions_and_team_filter_excludes_them(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();

        $climbing = Activity::factory()->create(['name' => 'Filter Climbing']);
        $team->addActivity($climbing);

        $booking = Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'activity_id' => $climbing->id,
            'start_at' => now()->subDays(2)->setTime(10, 0),
            'end_at' => now()->subDays(2)->setTime(12, 0),
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $linked = LogbookEntry::factory()->create([
            'user_id' => $member->id,
            'booking_id' => $booking->id,
            'notes' => 'Linked keep',
        ]);

        $external = LogbookEntry::factory()->external()->create([
            'user_id' => $member->id,
            'occurred_on' => now()->subDay()->toDateString(),
            'activity_label' => 'Filter Climbing',
            'venue_name' => 'External Crag',
            'notes' => 'External keep',
        ]);

        $oldExternal = LogbookEntry::factory()->external()->create([
            'user_id' => $member->id,
            'occurred_on' => now()->subMonths(2)->toDateString(),
            'activity_label' => 'Filter Climbing',
            'venue_name' => 'Old Crag',
            'notes' => 'External drop',
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        Livewire::test(LogbookPage::class)
            ->assertCanSeeTableRecords([$linked, $external, $oldExternal])
            ->filterTable('activity', ['Filter Climbing'])
            ->assertCanSeeTableRecords([$linked, $external, $oldExternal])
            ->filterTable('schedule', [
                'from' => now()->subDays(7)->toDateString(),
                'to' => now()->toDateString(),
            ])
            ->assertCanSeeTableRecords([$linked, $external])
            ->assertCanNotSeeTableRecords([$oldExternal])
            ->filterTable('team_id', $team->id)
            ->assertCanSeeTableRecords([$linked])
            ->assertCanNotSeeTableRecords([$external, $oldExternal]);
    }

    public function test_cross_panel_logbook_link_reuses_outstanding_badge(): void
    {
        $member = User::factory()->teamMember()->create();
        $booking = $this->pastBooking();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);
        $this->actingAs($member);

        $this->assertSame('1', LogbookPage::getNavigationBadge());
        $this->assertSame(LogbookPage::getNavigationBadge(), CrossPanelLinks::logbook()->getBadge());
    }

    public function test_outstanding_badge_counts_sessions_from_other_teams_tenants(): void
    {
        $member = User::factory()->create();
        $climbing = Team::factory()->create(['name' => 'Climbing']);
        $archery = Team::factory()->create(['name' => 'Archery']);
        $climbing->grant($member, MembershipRole::Member);
        $archery->grant($member, MembershipRole::Member);

        $booking = $this->pastBooking($climbing);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($archery);

        $this->assertSame('1', LogbookPage::getNavigationBadge());
        $this->assertSame('1', CrossPanelLinks::logbook()->getBadge());
    }

    private function pastBooking(?Team $team = null): Booking
    {
        if (! $team instanceof Team) {
            $manager = User::factory()->teamManager()->create();
            $team = $manager->teams()->first();
            $this->assertNotNull($team);
        }

        return Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'start_at' => now()->subHours(4),
            'end_at' => now()->subHours(2),
        ]);
    }

    private function cancelledBooking(?Team $team = null): Booking
    {
        if (! $team instanceof Team) {
            $manager = User::factory()->teamManager()->create();
            $team = $manager->teams()->first();
            $this->assertNotNull($team);
        }

        return Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'start_at' => now()->subHours(4),
            'end_at' => now()->subHours(2),
            'status' => BookingStatus::Cancelled,
        ]);
    }

    private function futureBooking(): Booking
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->first();
        $this->assertNotNull($team);

        return Booking::factory()->confirmed()->create([
            'team_id' => $team->id,
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHours(2),
        ]);
    }

    private function attend(Booking $booking, User $user, BookingAttendeeStatus $status): void
    {
        $booking->attendees()->syncWithoutDetaching([
            $user->id => [
                'status' => $status->value,
                'token' => BookingAttendance::generateToken(),
            ],
        ]);
    }
}
