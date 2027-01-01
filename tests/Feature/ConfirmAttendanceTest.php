<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\ConfirmAttendanceAction;
use App\Enums\BookingAttendeeStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\Bookings\RelationManagers\AttendeesRelationManager;
use App\Mail\BookingChangedMail;
use App\Mail\BookingIcsRefreshMail;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AttendanceRecordedNotification;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use ReflectionClass;
use ReflectionMethod;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Activity as ActivityLog;
use Tests\TestCase;

final class ConfirmAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_past_booking_attendance_uses_past_tense_labels(): void
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDay(),
        ]);
        $member = User::factory()->teamMember()->create();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $attendance = $booking->attendees()->findOrFail($member->id)->attendance;

        $this->assertInstanceOf(PastBookingAttendeeStatus::class, $attendance->status);
        $this->assertSame(BookingAttendeeStatus::Accepted->value, $attendance->status->value);
        $this->assertTrue($attendance->status->isSame(BookingAttendeeStatus::Accepted));
        $this->assertSame(__('Helped'), $attendance->status->getLabel());
        $this->assertSame(__('You said you helped.'), $attendance->status->responseSentence());
        $this->assertTrue($attendance->isAccepted());
    }

    public function test_future_booking_attendance_keeps_future_labels(): void
    {
        $booking = Booking::factory()->confirmed()->create();
        $member = User::factory()->teamMember()->create();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $attendance = $booking->attendees()->findOrFail($member->id)->attendance;

        $this->assertInstanceOf(BookingAttendeeStatus::class, $attendance->status);
        $this->assertSame(__('Can help'), $attendance->status->getLabel());
    }

    public function test_past_and_future_attendee_status_share_the_same_instance_api(): void
    {
        $this->assertSame(
            $this->publicInstanceMethods(BookingAttendeeStatus::class),
            $this->publicInstanceMethods(PastBookingAttendeeStatus::class),
        );
    }

    public function test_booking_status_mail_renders_past_tense_attendance_copy(): void
    {
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDay(),
        ]);
        $member = User::factory()->teamMember()->create();
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $mail = new BookingChangedMail($booking, $member, changes: ['notes']);

        $this->assertInstanceOf(PastBookingAttendeeStatus::class, $mail->attendance?->status);
        $html = $mail->render();

        $this->assertStringContainsString(__('You said you helped.'), $html);
        $this->assertStringNotContainsString(__('You said you can help.'), $html);
        $this->assertStringContainsString('View booking', $html);
        $this->assertStringNotContainsString('View response', $html);
    }

    public function test_confirm_attendees_action_is_hidden_before_session_day(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->addDays(2)->setTime(9, 30),
            'end_at' => now()->addDays(2)->setTime(11, 30),
        ]);

        $this->actingAs($manager);

        $this->guests($booking)->assertTableActionHidden('confirmAttendees');
    }

    public function test_blank_mark_leaves_unconfirmed_accepted_in_needs_confirming(): void
    {
        Mail::fake();
        Notification::fake();

        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($manager);

        $this->guests($booking)
            ->assertTableActionVisible('confirmAttendees')
            ->callTableAction('confirmAttendees', data: [
                'needs_confirming' => [[
                    'user_id' => (string) $member->id,
                    'name' => $member->name,
                    'mark' => null,
                ]],
                'confirmed' => [],
            ]);

        $attendance = $booking->fresh()->attendees()->findOrFail($member->id)->attendance;
        $this->assertTrue($attendance->isAccepted());
        $this->assertNull($attendance->attendance_confirmed_at);
        Notification::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_confirm_attendees_add_person_field_stays_hidden_until_revealed(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($manager);

        $this->guests($booking)
            ->mountTableAction('confirmAttendees')
            ->assertFormFieldHidden('add_user_id')
            ->assertSet('mountedActions.0.data.show_add_person', false)
            ->set('mountedActions.0.data.show_add_person', true)
            ->assertFormFieldVisible('add_user_id');
    }

    public function test_confirm_attendees_preconfirms_people_added_from_search(): void
    {
        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ]);
        $walkIn = User::factory()->teamMember($booking->team)->create(['name' => 'Walk In']);
        $this->attend($booking, $walkIn, BookingAttendeeStatus::Declined);

        $this->actingAs($manager);

        $form = $this->guests($booking)
            ->mountTableAction('confirmAttendees')
            ->set('mountedActions.0.data.show_add_person', true)
            ->set('mountedActions.0.data.add_user_id', (string) $walkIn->id);

        $needs = $form->get('mountedActions.0.data.needs_confirming') ?? [];
        $this->assertIsArray($needs);
        $needs = collect($needs)->values();
        $added = $needs->firstWhere('user_id', (string) $walkIn->id);

        $this->assertNotNull($added);
        $this->assertSame(ConfirmAttendanceAction::MARK_CONFIRM, $added['mark'] ?? null);
        $this->assertNull($form->get('mountedActions.0.data.add_user_id'));
    }

    public function test_confirm_accepted_moves_person_to_confirmed_section(): void
    {
        Mail::fake();
        Notification::fake();

        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'timezone' => 'Europe/London',
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Tentative);

        $this->actingAs($manager);

        $this->guests($booking)
            ->callTableAction('confirmAttendees', data: [
                'needs_confirming' => [[
                    'user_id' => (string) $member->id,
                    'name' => $member->name,
                    'mark' => ConfirmAttendanceAction::MARK_CONFIRM,
                ]],
                'confirmed' => [],
            ]);

        $attendance = $booking->fresh()->attendees()->findOrFail($member->id)->attendance;
        $this->assertTrue($attendance->isAccepted());
        $this->assertInstanceOf(Carbon::class, $attendance->attendance_confirmed_at);

        $form = $this->guests($booking)->mountTableAction('confirmAttendees');
        $confirmedRows = $form->get('mountedActions.0.data.confirmed') ?? [];
        $this->assertIsArray($confirmedRows);
        $confirmedRows = collect($confirmedRows)->values();

        $this->assertSame([], $form->get('mountedActions.0.data.needs_confirming') ?? []);
        $this->assertCount(1, $confirmedRows);
        $this->assertSame((string) $member->id, $confirmedRows[0]['user_id']);
        $this->assertSame(ConfirmAttendanceAction::MARK_CONFIRM, $confirmedRows[0]['mark']);

        Notification::assertNotSentTo($member, AttendanceRecordedNotification::class);
        Mail::assertQueued(BookingIcsRefreshMail::class, fn (BookingIcsRefreshMail $mail): bool => $mail->hasTo($member->email));
    }

    public function test_confirm_declined_removes_person_from_rollcall_list(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $accepted = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ]);
        $this->attend($booking, $accepted, BookingAttendeeStatus::Accepted);

        $this->actingAs($manager);

        resolve(ConfirmAttendanceAction::class)($booking, $manager, [
            (string) $accepted->id => ConfirmAttendanceAction::MARK_DECLINE,
        ]);

        $attendance = $booking->fresh()->attendees()->findOrFail($accepted->id)->attendance;
        $this->assertTrue($attendance->isDeclined());
        $this->assertNull($attendance->attendance_confirmed_at);

        $form = $this->guests($booking)->mountTableAction('confirmAttendees');

        $this->assertSame([], $form->get('mountedActions.0.data.needs_confirming') ?? []);
        $this->assertSame([], $form->get('mountedActions.0.data.confirmed') ?? []);
        Mail::assertQueued(BookingIcsRefreshMail::class);
    }

    public function test_lead_can_confirm_attendees(): void
    {
        $lead = User::factory()->teamMember()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'lead_instructor_id' => $lead->id,
        ]);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($lead);

        $this->guests($booking)
            ->assertTableActionVisible('confirmAttendees')
            ->callTableAction('confirmAttendees', data: [
                'needs_confirming' => [[
                    'user_id' => (string) $member->id,
                    'name' => $member->name,
                    'mark' => ConfirmAttendanceAction::MARK_CONFIRM,
                ]],
                'confirmed' => [],
            ]);

        $this->assertInstanceOf(Carbon::class, $booking->fresh()->attendees()->findOrFail($member->id)->attendance->attendance_confirmed_at);
    }

    public function test_new_rollcall_attendees_must_be_current_members_of_the_booking_team(): void
    {
        $lead = User::factory()->teamMember()->create();
        $team = $lead->teams()->firstOrFail();
        $outsideMember = User::factory()->teamMember(Team::factory()->create())->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'lead_instructor_id' => $lead->getKey(),
        ]);

        try {
            resolve(ConfirmAttendanceAction::class)($booking, $lead, [
                (string) $outsideMember->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
            ]);
            $this->fail('An out-of-team person must not be added during rollcall.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('booking_user', [
                'booking_id' => $booking->getKey(),
                'user_id' => $outsideMember->getKey(),
            ]);
        }
    }

    public function test_suspended_team_members_cannot_be_added_during_rollcall(): void
    {
        $lead = User::factory()->teamMember()->create();
        $team = $lead->teams()->firstOrFail();
        $suspendedMember = User::factory()->teamMember($team)->create(['suspended' => true]);
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'lead_instructor_id' => $lead->getKey(),
        ]);

        try {
            resolve(ConfirmAttendanceAction::class)($booking, $lead, [
                (string) $suspendedMember->getKey() => ConfirmAttendanceAction::MARK_CONFIRM,
            ]);
            $this->fail('A suspended person must not be added during rollcall.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('booking_user', [
                'booking_id' => $booking->getKey(),
                'user_id' => $suspendedMember->getKey(),
            ]);
        }
    }

    public function test_confirming_accepted_attendance_does_not_write_an_activity_row(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create(['name' => 'Casey']);
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Accepted);

        $this->actingAs($manager);

        resolve(ConfirmAttendanceAction::class)($booking, $manager, [
            (string) $member->id => ConfirmAttendanceAction::MARK_CONFIRM,
        ]);

        $this->assertInstanceOf(Carbon::class, $booking->fresh()->attendees()->findOrFail($member->id)->attendance->attendance_confirmed_at);
        $this->assertNull(ActivityLog::query()->where('event', 'attendance_confirmed')->first());
    }

    public function test_confirming_a_status_change_writes_past_tense_activity(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create(['name' => 'Casey']);
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ]);
        $this->attend($booking, $member, BookingAttendeeStatus::Tentative);

        $this->actingAs($manager);

        resolve(ConfirmAttendanceAction::class)($booking, $manager, [
            (string) $member->id => ConfirmAttendanceAction::MARK_CONFIRM,
        ]);

        $activity = ActivityLog::query()->where('event', 'attendance_confirmed')->first();
        $this->assertInstanceOf(Activity::class, $activity);
        $this->assertSame('Confirmed Helped for Casey.', $activity->description);
        $this->assertSame(BookingAttendeeStatus::Accepted->value, $activity->properties['status']);
        $this->assertSame('rollcall', $activity->properties['via']);
        $this->assertSame($member->id, $activity->properties['attendee_id']);
    }

    /**
     * @return Testable<AttendeesRelationManager>
     */
    private function guests(Booking $booking): Testable
    {
        return Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ]);
    }

    private function attend(Booking $booking, User $user, BookingAttendeeStatus $status): void
    {
        $booking->attendees()->attach($user->id, [
            'status' => $status->value,
            'token' => BookingAttendance::generateToken(),
        ]);
    }

    /**
     * @param  class-string  $enum
     * @return list<string>
     */
    private function publicInstanceMethods(string $enum): array
    {
        return collect((new ReflectionClass($enum))->getMethods(ReflectionMethod::IS_PUBLIC))
            ->filter(fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === $enum
                && ! $method->isStatic())
            ->map(fn (ReflectionMethod $method): string => $method->getName())
            ->sort()
            ->values()
            ->all();
    }
}
