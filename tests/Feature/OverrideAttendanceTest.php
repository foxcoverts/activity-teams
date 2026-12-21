<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AddAttendeeAction;
use App\Actions\ConfirmAttendanceAction;
use App\Actions\OverrideAttendanceAction;
use App\Actions\RespondToBookingAction;
use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\MembershipRole;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\Bookings\RelationManagers\AttendeesRelationManager;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Mail\AttendanceRecordedMail;
use App\Mail\BookingIcsRefreshMail;
use App\Mail\BookingInviteMail;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Notifications\AttendanceRecordedNotification;
use App\Notifications\LeadNeededNotification;
use App\Support\Avatars;
use App\Support\BookingMailThread;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Activity as ActivityLog;
use Tests\TestCase;

final class OverrideAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_a_manager_can_record_attendance_from_the_roster(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create(['name' => 'Alex Leader']);
        $member = User::factory()->teamMember()->create(['name' => 'Casey']);
        $other = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $this->attend($booking, $member, BookingAttendeeStatus::NeedsAction);
        $this->attend($booking, $other, BookingAttendeeStatus::NeedsAction);

        $this->actingAs($manager);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])
            ->assertTableActionVisible('editAttendance', $member)
            ->assertTableActionHasLabel('editAttendance', 'Edit', $member)
            ->mountTableAction('editAttendance', $member)
            ->assertSchemaComponentExists('user_id', checkComponentUsing: function (Select $select) use ($member): bool {
                $label = $select->getOptions()[(string) $member->id] ?? null;

                return $select->isDisabled()
                    && is_string($label)
                    && str_contains($label, $member->name)
                    && str_contains($label, e(Avatars::userUrl($member, 64)));
            })
            ->assertSchemaComponentExists('response', checkComponentUsing: fn (ToggleButtons $buttons): bool => array_keys($buttons->getOptions()) === [
                BookingAttendeeResponse::Yes->value,
                BookingAttendeeResponse::No->value,
                BookingAttendeeResponse::Maybe->value,
            ]
                && $buttons->getIcon(BookingAttendeeResponse::Yes->value) === BookingAttendeeResponse::Yes->getIcon()
                && $buttons->getColor(BookingAttendeeResponse::Maybe->value) === BookingAttendeeResponse::Maybe->getColor())
            ->setTableActionData([
                'response' => BookingAttendeeResponse::Yes->value,
                'comment' => 'Said yes in person',
            ])
            ->callMountedTableAction();

        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->attendees()->findOrFail($member->id)->attendance->status,
        );
        $this->assertSame('Said yes in person', $booking->attendees()->findOrFail($member->id)->attendance->comment);

        $activity = ActivityLog::query()->where('event', 'attendance_updated')->first();
        $this->assertInstanceOf(Activity::class, $activity);
        $this->assertSame($manager->id, $activity->causer_id);
        $this->assertSame('Recorded Can help for Casey.', $activity->description);
        $this->assertSame('manager', $activity->properties['via']);
        $this->assertSame($member->id, $activity->properties['attendee_id']);

        $team = $manager->managedTeams()->first();

        Livewire::test(ViewBooking::class, ['record' => $booking->getRouteKey()])
            ->assertSee('recorded')
            ->assertSee('Can help')
            ->assertSeeHtml('<strong>Can help</strong>')
            ->assertSee('Casey')
            ->assertSee('Alex Leader')
            ->assertSeeHtml(MemberResource::getUrl('view', ['record' => $manager], panel: 'teams', tenant: $team))
            ->assertSeeHtml(MemberResource::getUrl('view', ['record' => $member], panel: 'teams', tenant: $team));

        $this->assertTrue($member->notifications()->where('type', AttendanceRecordedNotification::class)->exists());
        $this->assertFalse($other->notifications()->where('type', AttendanceRecordedNotification::class)->exists());

        $mail = new AttendanceRecordedMail($booking, $member);
        $html = $mail->render();
        $recorded = strpos($html, 'A manager recorded your attendance as Can help.');

        $this->assertSame(BookingMailThread::subject($booking, 'Attendance'), $mail->envelope()->subject);
        $this->assertNotFalse($recorded);
        $this->assertStringContainsString('Said yes in person', $html);
        $this->assertLessThan($recorded, strpos($html, $booking->activity->name));
        $this->assertLessThan(strpos($html, 'View response'), $recorded);
        Mail::assertNothingQueued();
    }

    public function test_a_member_cannot_edit_attendance_from_the_roster_and_their_own_answer_is_not_emailed(): void
    {
        Mail::fake();

        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $this->attend($booking, $member, BookingAttendeeStatus::NeedsAction);

        $this->actingAs($member);

        $attendance = $booking->attendees()->findOrFail($member->id)->attendance;
        $this->assertFalse($member->can('override', $attendance));

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])
            ->assertSuccessful()
            ->assertTableActionHidden('editAttendance', $member);

        (new RespondToBookingAction($booking))($member, BookingAttendeeStatus::Accepted);

        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_a_manager_recording_their_own_attendance_stays_silent(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $booking = Booking::factory()->create();
        $this->attend($booking, $manager, BookingAttendeeStatus::NeedsAction);

        resolve(OverrideAttendanceAction::class)(
            $booking,
            $manager,
            $manager,
            BookingAttendeeStatus::Accepted,
            'Said yes in the hut',
        );

        $this->assertSame(
            BookingAttendeeStatus::Accepted,
            $booking->attendees()->findOrFail($manager->id)->attendance->status,
        );
        $this->assertFalse(
            $manager->notifications()->where('type', AttendanceRecordedNotification::class)->exists(),
        );
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_a_maybe_recorded_by_a_manager_asks_for_a_definite_answer(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->create();
        $this->attend($booking, $member, BookingAttendeeStatus::NeedsAction);

        resolve(OverrideAttendanceAction::class)($booking, $member, $manager, BookingAttendeeStatus::Tentative);

        $this->assertTrue($member->notifications()->where('type', AttendanceRecordedNotification::class)->exists());

        $mail = new AttendanceRecordedMail($booking, $member);
        $html = $mail->render();
        $token = $booking->attendees()->findOrFail($member->id)->attendance->token;

        $this->assertStringContainsString('A manager recorded your attendance as Maybe.', $html);
        $this->assertStringNotContainsString('Please update your response.', $html);
        $this->assertStringContainsString('Can you attend this event?', $html);
        $this->assertStringContainsString(e(route('respond', [$booking, $member, 'invite' => $token, 'choice' => 'accepted'])), $html);
        $this->assertStringContainsString(e(route('respond', [$booking, $member, 'invite' => $token, 'choice' => 'tentative'])), $html);
        $this->assertStringContainsString(e(route('respond', [$booking, $member, 'invite' => $token, 'choice' => 'declined'])), $html);
        $this->assertStringNotContainsString('View response', $html);
        Mail::assertNothingQueued();
    }

    public function test_a_past_booking_can_be_corrected_without_email_and_keeps_its_status(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $lead = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDay(),
            'lead_instructor_id' => $lead->id,
        ]);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);

        $this->actingAs($manager);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])->assertTableActionVisible('editAttendance', $lead);

        resolve(OverrideAttendanceAction::class)($booking, $lead, $manager, BookingAttendeeStatus::Declined);

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNull($booking->lead_instructor_id);
        $this->assertTrue(
            $booking->attendees()->findOrFail($lead->id)->attendance->status->isSame(BookingAttendeeStatus::Declined),
        );
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_recording_that_an_upcoming_lead_cannot_attend_returns_the_booking_to_tentative(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $otherManager = User::factory()->create();
        $manager->managedTeams()->first()->grant($otherManager, MembershipRole::Manager);
        $lead = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'lead_instructor_id' => $lead->id,
        ]);
        $this->attend($booking, $lead, BookingAttendeeStatus::Accepted);

        resolve(OverrideAttendanceAction::class)($booking, $lead, $manager, BookingAttendeeStatus::Tentative);

        $booking->refresh();
        $this->assertSame(BookingStatus::Tentative, $booking->status);
        $this->assertNull($booking->lead_instructor_id);
        $this->assertSame(
            ['lead_stepped_down'],
            $booking->activities()->where('event', '!=', 'created')->orderBy('id')->pluck('event')->all(),
        );
        $this->assertTrue($lead->notifications()->where('type', AttendanceRecordedNotification::class)->exists());
        $this->assertTrue($otherManager->notifications()->where('type', LeadNeededNotification::class)->exists());
        $this->assertFalse($manager->notifications()->where('type', LeadNeededNotification::class)->exists());
        Mail::assertNothingQueued();
    }

    public function test_a_cancelled_booking_refuses_an_attendance_edit(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->cancelled()->create();
        $this->attend($booking, $member, BookingAttendeeStatus::NeedsAction);

        $this->actingAs($manager);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])->assertTableActionHidden('editAttendance', $member);

        try {
            resolve(OverrideAttendanceAction::class)($booking, $member, $manager, BookingAttendeeStatus::Accepted);
            $this->fail('Attendance on a cancelled booking was saved.');
        } catch (ValidationException $validationException) {
            $this->assertArrayHasKey('status', $validationException->errors());
        }

        $this->assertSame(
            BookingAttendeeStatus::NeedsAction,
            $booking->attendees()->findOrFail($member->id)->attendance->status,
        );
    }

    public function test_a_manager_can_add_someone_with_a_known_response(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $already = User::factory()->teamMember()->create(['name' => 'Already There']);
        $member = User::factory()->teamMember()->create(['name' => 'Casey']);
        $booking = Booking::factory()->create();
        $this->attend($booking, $already, BookingAttendeeStatus::Accepted);

        $this->actingAs($manager);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])
            ->assertTableActionVisible('invite')
            ->assertTableActionVisible('add')
            ->assertTableActionHasLabel('add', 'Add')
            ->mountTableAction('add')
            ->assertSchemaComponentExists('user_id', checkComponentUsing: function (Select $select) use ($already, $member): bool {
                $options = $select->getOptions();
                $label = $options[(string) $member->id] ?? null;

                return is_string($label)
                    && str_contains($label, 'Casey')
                    && str_contains($label, e(Avatars::userUrl($member, 64)))
                    && ! array_key_exists((string) $already->id, $options);
            })
            ->setTableActionData([
                'user_id' => $member->id,
                'response' => BookingAttendeeResponse::Yes,
                'comment' => 'Said yes in person',
            ])
            ->callMountedTableAction();

        $attendance = $booking->attendees()->findOrFail($member->id)->attendance;
        $this->assertSame(BookingAttendeeStatus::Accepted, $attendance->status);
        $this->assertSame('Said yes in person', $attendance->comment);

        $activity = ActivityLog::query()->where('event', 'attendance_updated')->first();
        $this->assertSame('Recorded Can help for Casey.', $activity->description);
        $this->assertSame('manager', $activity->properties['via']);

        $this->assertTrue($member->notifications()->where('type', AttendanceRecordedNotification::class)->exists());
        Mail::assertNotSent(BookingInviteMail::class);
        Mail::assertNothingQueued();
    }

    public function test_a_past_booking_can_gain_an_attendee_via_confirm_attendees(): void
    {
        Mail::fake();

        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->confirmed()->create([
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDay(),
        ]);

        $this->actingAs($manager);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])
            ->assertTableActionHidden('invite')
            ->assertTableActionHidden('add')
            ->assertTableActionVisible('confirmAttendees')
            ->callTableAction('confirmAttendees', data: [
                'needs_confirming' => [[
                    'user_id' => (string) $member->id,
                    'name' => $member->name,
                    'mark' => ConfirmAttendanceAction::MARK_DECLINE,
                ]],
                'confirmed' => [],
            ]);

        $attendance = $booking->attendees()->findOrFail($member->id)->attendance;
        $this->assertTrue($attendance->status->isSame(BookingAttendeeStatus::Declined));
        $this->assertSame(__('Did not attend'), $attendance->status->getLabel());
        Mail::assertNotSent(BookingInviteMail::class);
        Mail::assertQueued(BookingIcsRefreshMail::class);
    }

    public function test_a_cancelled_booking_refuses_adding_an_attendee(): void
    {
        $manager = User::factory()->teamManager()->create();
        $member = User::factory()->teamMember()->create();
        $booking = Booking::factory()->cancelled()->create();

        $this->actingAs($manager);

        Livewire::test(AttendeesRelationManager::class, [
            'ownerRecord' => $booking,
            'pageClass' => ViewBooking::class,
        ])->assertTableActionHidden('add');

        try {
            resolve(AddAttendeeAction::class)($booking, $member, $manager, BookingAttendeeStatus::Accepted);
            $this->fail('An attendee was added to a cancelled booking.');
        } catch (ValidationException $validationException) {
            $this->assertArrayHasKey('user_id', $validationException->errors());
        }

        $this->assertNull($booking->attendees()->find($member->id));
    }

    private function attend(Booking $booking, User $user, BookingAttendeeStatus $status): void
    {
        $booking->attendees()->attach($user->id, [
            'status' => $status->value,
            'token' => BookingAttendance::generateToken(),
        ]);
    }
}
