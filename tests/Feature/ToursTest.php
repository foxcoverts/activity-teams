<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Enums\MerchandiseOrderStatus;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TeamFeature;
use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Pages\Feeds;
use App\Filament\Member\Pages\Logbook;
use App\Filament\Member\Pages\NotificationSettings;
use App\Filament\Member\Resources\Bookings\Pages\ListBookings as MemberListBookings;
use App\Filament\Member\Resources\Keys\Pages\ListKeys;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboard;
use App\Filament\Teams\Pages\ManagerDashboard;
use App\Filament\Teams\Pages\MerchandiseGoodsIn;
use App\Filament\Teams\Pages\MerchandisePicking;
use App\Filament\Teams\Resources\Activities\Pages\ListActivities;
use App\Filament\Teams\Resources\Bookings\Pages\CreateBooking;
use App\Filament\Teams\Resources\Bookings\Pages\ListBookings;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Teams\Resources\EquipmentSets\Pages\ManageEquipmentSets;
use App\Filament\Teams\Resources\Keys\Pages\ListKeys as TeamsListKeys;
use App\Filament\Teams\Resources\Members\Pages\ListMembers;
use App\Filament\Teams\Resources\MerchandiseBackorders\Pages\ManageMerchandiseBackorders;
use App\Filament\Teams\Resources\MerchandiseBasketLines\Pages\ListMerchandiseBasketLines;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\CreateMerchandiseItem;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\EditMerchandiseItem;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\ListMerchandiseItems;
use App\Filament\Teams\Resources\MerchandiseOrders\Pages\ListMerchandiseOrders;
use App\Filament\Teams\Resources\MerchandiseShops\Pages\ListMerchandiseShops;
use App\Filament\Teams\Resources\MerchandiseShops\Pages\ViewMerchandiseShop;
use App\Filament\Teams\Resources\Venues\Pages\ListVenues;
use App\Filament\Tours\TourHost;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\EquipmentSet;
use App\Models\EquipmentSetGroup;
use App\Models\Key;
use App\Models\Lock;
use App\Models\MerchandiseItem;
use App\Models\MerchandiseOrder;
use App\Models\MerchandiseOrderLine;
use App\Models\MerchandiseSupplier;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Models\UserTourCompletion;
use App\Models\Venue;
use App\Notifications\LeadNeededNotification;
use App\Tours\Assignee\RespondToTaskTour;
use App\Tours\Attendee\BookingViewTour;
use App\Tours\Attendee\MaybeBookingTour;
use App\Tours\Attendee\RespondToBookingTour;
use App\Tours\LeadInstructor\CompleteDebriefTour;
use App\Tours\LeadInstructor\LeadInstructorTour;
use App\Tours\Manager\ActivitiesTour;
use App\Tours\Manager\CreateBookingTour;
use App\Tours\Manager\EquipmentSetsTour;
use App\Tours\Manager\InviteBookingPeopleTour;
use App\Tours\Manager\InviteTeamMembersTour;
use App\Tours\Manager\ManageBookingAttendanceTour;
use App\Tours\Manager\MerchandiseBackordersTour;
use App\Tours\Manager\MerchandiseCatalogueTour;
use App\Tours\Manager\MerchandiseGoodsInTour;
use App\Tours\Manager\MerchandiseOrderReviewTour;
use App\Tours\Manager\MerchandisePickingTour;
use App\Tours\Manager\MerchandiseStockTour;
use App\Tours\Manager\OrganiseEquipmentSetsTour;
use App\Tours\Manager\VenuesTour;
use App\Tours\Member\LogbookTour;
use App\Tours\Member\MerchandiseShopTour;
use App\Tours\Member\OpenTeamTour;
use App\Tours\Member\PassKeyTour;
use App\Tours\RegisteredTours;
use App\Tours\TourCompletions;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourRegistry;
use App\Tours\TourStep;
use App\Tours\User\AvatarTour;
use App\Tours\User\CalendarFeedsTour;
use App\Tours\User\DashboardTour;
use App\Tours\User\InboxTour;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

class ToursTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-03 12:00:00');
        Filament::setCurrentPanel('member');
        app(TourRegistry::class)->setTours(RegisteredTours::all());
    }

    private function outstandingInvite(User $user, ?Team $team = null): Booking
    {
        $team ??= $user->teams()->firstOrFail();

        $booking = Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => '2026-12-10 18:00:00',
                'end_at' => '2026-12-10 20:00:00',
            ]);

        $booking->attendees()->attach($user->getKey(), [
            'status' => BookingAttendeeStatus::NeedsAction->value,
        ]);

        return $booking;
    }

    private function maybeInvite(User $user, ?Team $team = null): Booking
    {
        $team ??= $user->teams()->firstOrFail();

        $booking = Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => '2026-12-10 18:00:00',
                'end_at' => '2026-12-10 20:00:00',
            ]);

        $booking->attendees()->attach($user->getKey(), [
            'status' => BookingAttendeeStatus::Tentative->value,
        ]);

        return $booking;
    }

    private function outstandingDebrief(User $user, ?Team $team = null): Booking
    {
        $team ??= $user->teams()->firstOrFail();
        $team->enableFeature(TeamFeature::Debrief, now()->subMonths(2));
        $team->save();

        return Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => now()->subHours(3),
                'end_at' => now()->subMinutes(30),
                'lead_instructor_id' => $user->getKey(),
            ]);
    }

    private function suitableLedBooking(User $lead, ?Team $team = null): Booking
    {
        $team ??= $lead->teams()->firstOrFail();
        $other = User::factory()->teamMember()->create();
        $team->grant($other, MembershipRole::Member);

        $booking = Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => now()->addDay()->setTime(18, 0),
                'end_at' => now()->addDay()->setTime(20, 0),
                'lead_instructor_id' => $lead->getKey(),
            ]);

        $booking->attendees()->attach([
            $lead->getKey() => ['status' => BookingAttendeeStatus::Accepted->value],
            $other->getKey() => ['status' => BookingAttendeeStatus::Accepted->value],
        ]);

        return $booking;
    }

    public function test_auto_start_dispatches_an_unplayed_tour_on_mount(): void
    {
        $user = User::factory()->create(['tours_auto_start' => true]);

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->assertOk();

        $this->assertTrue(
            app(TourRegistry::class)->nextAutoStart($user, Dashboard::class, app(TourCompletions::class)) instanceof DashboardTour,
        );
    }

    public function test_help_modal_keeps_page_tours_when_opened_without_a_page_route(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);
        $registry = app(TourRegistry::class);
        $completions = app(TourCompletions::class);

        $component = Livewire::actingAs($user)
            ->withHeaders(['Referer' => Dashboard::getUrl()])
            ->test(TourHost::class);

        $this->assertSame(Dashboard::class, $component->get('pageClass'));
        $this->assertTrue($component->instance()->shouldShowShortcut());
        $this->assertSame(
            [DashboardTour::KEY],
            $registry->unplayedForPage($user, $component->get('pageClass'), $completions)->map->key()->all(),
        );
        $this->assertFalse(
            $registry->otherTours($user, $component->get('pageClass'))
                ->contains(fn ($tour): bool => $tour->key() === CreateBookingTour::KEY),
            'Manager-only tours stay out of Help when the user manages no teams',
        );
    }

    public function test_help_hides_manager_tours_from_members_who_manage_no_teams(): void
    {
        $member = User::factory()->teamMember()->create(['tours_auto_start' => false]);
        $manager = User::factory()->teamManager()->create(['tours_auto_start' => false]);

        $this->assertFalse((new CreateBookingTour)->isOffered($member));
        $this->assertFalse((new ActivitiesTour)->isOffered($member));
        $this->assertFalse((new VenuesTour)->isOffered($member));
        $this->assertTrue((new CreateBookingTour)->isOffered($manager));

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');

        $memberOther = collect(
            $method->invoke(
                Livewire::actingAs($member)
                    ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
                    ->instance(),
            )['other'],
        )->pluck('key');

        $managerOther = collect(
            $method->invoke(
                Livewire::actingAs($manager)
                    ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
                    ->instance(),
            )['other'],
        )->pluck('key');

        $this->assertFalse($memberOther->contains(CreateBookingTour::KEY));
        $this->assertFalse($memberOther->contains(ActivitiesTour::KEY));
        $this->assertFalse($memberOther->contains(VenuesTour::KEY));
        $this->assertTrue($managerOther->contains(CreateBookingTour::KEY));
        $this->assertTrue($managerOther->contains(ActivitiesTour::KEY));
        $this->assertTrue($managerOther->contains(VenuesTour::KEY));
    }

    public function test_other_page_tours_in_help_include_finished_state_for_start_vs_replay(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        UserTourCompletion::factory()->create([
            'user_id' => $user->getKey(),
            'tour_key' => CalendarFeedsTour::KEY,
        ]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => NotificationSettings::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $feeds = collect($data['other'])->firstWhere('key', CalendarFeedsTour::KEY);

        $this->assertNotNull($feeds);
        $this->assertTrue($feeds['finished']);
    }

    public function test_auto_start_is_skipped_when_the_user_preference_is_off(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        $this->assertNull(
            app(TourRegistry::class)->nextAutoStart($user, Dashboard::class, app(TourCompletions::class)),
        );

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->assertOk();
    }

    public function test_auto_start_is_skipped_when_the_tour_was_already_completed(): void
    {
        $user = User::factory()->create(['tours_auto_start' => true]);

        UserTourCompletion::factory()->create([
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);

        $this->assertNull(
            app(TourRegistry::class)->nextAutoStart($user, Dashboard::class, app(TourCompletions::class)),
        );

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->assertOk();
    }

    public function test_dismissing_a_tour_records_a_skip_and_hides_the_shortcut(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class]);

        $this->assertTrue($component->instance()->shouldShowShortcut());

        $component->call('dismissTour', DashboardTour::KEY);

        $this->assertDatabaseHas('user_tour_completions', [
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);
        $this->assertNotNull(
            UserTourCompletion::query()->where('tour_key', DashboardTour::KEY)->value('skipped_at'),
        );
        $this->assertFalse($component->refresh()->instance()->shouldShowShortcut());
    }

    public function test_finishing_a_tour_records_completion(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->call('tourFinished', DashboardTour::KEY);

        $this->assertDatabaseHas('user_tour_completions', [
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);
        $this->assertNotNull(
            UserTourCompletion::query()->where('tour_key', DashboardTour::KEY)->value('completed_at'),
        );
    }

    public function test_replay_clears_completion_and_dispatches_the_tour_again(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        UserTourCompletion::factory()->create([
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class]);

        $this->assertFalse($component->instance()->shouldShowShortcut());

        $component
            ->call('replayTour', DashboardTour::KEY)
            ->assertOk()
            ->assertSet('activeTourKey', DashboardTour::KEY);

        $this->assertTrue($component->instance()->shouldShowShortcut());
        $this->assertDatabaseMissing('user_tour_completions', [
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);
    }

    public function test_finishing_a_tour_clears_the_active_shortcut_flag(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->call('startTour', DashboardTour::KEY)
            ->assertSet('activeTourKey', DashboardTour::KEY)
            ->call('tourFinished', DashboardTour::KEY)
            ->assertSet('activeTourKey', null);

        $this->assertFalse(
            Livewire::actingAs($user)
                ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
                ->instance()
                ->shouldShowShortcut(),
        );
    }

    public function test_dormant_progress_keeps_the_help_shortcut_visible(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        UserTourCompletion::factory()->create([
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class]);

        $this->assertFalse($component->instance()->shouldShowShortcut());

        $component
            ->set('dormantTourKey', DashboardTour::KEY)
            ->set('dormantStepIndex', 2);

        $this->assertTrue($component->instance()->shouldShowShortcut());
    }

    public function test_resume_tour_dispatches_from_the_given_step_index(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->set('dormantTourKey', DashboardTour::KEY)
            ->set('dormantStepIndex', 3)
            ->call('resumeTour', DashboardTour::KEY, 3, Dashboard::class)
            ->assertSet('activeTourKey', DashboardTour::KEY)
            ->assertSet('dormantTourKey', null)
            ->assertSet('dormantStepIndex', null);

        $this->assertTrue($component->instance()->shouldShowShortcut());
    }

    public function test_resume_tour_clears_progress_when_unavailable(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->set('dormantTourKey', RespondToBookingTour::KEY)
            ->set('dormantStepIndex', 1)
            ->call('resumeTour', RespondToBookingTour::KEY, 1)
            ->assertSet('activeTourKey', null)
            ->assertSet('dormantTourKey', null);
    }

    public function test_help_view_includes_dormant_tour_key(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->set('dormantTourKey', DashboardTour::KEY)
            ->set('dormantStepIndex', 1);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $this->assertSame(DashboardTour::KEY, $data['dormantTourKey']);
    }

    public function test_toggling_auto_start_persists_on_the_user(): void
    {
        $user = User::factory()->create(['tours_auto_start' => true]);

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->set('toursAutoStart', false);

        $this->assertFalse($user->fresh()->tours_auto_start);
    }

    public function test_dashboard_tour_is_the_first_auto_start_for_a_new_user(): void
    {
        $registry = app(TourRegistry::class);
        $completions = app(TourCompletions::class);
        $user = User::factory()->create();

        $next = $registry->nextAutoStart($user, Dashboard::class, $completions);

        $this->assertInstanceOf(DashboardTour::class, $next);
        $this->assertSame(DashboardTour::KEY, $next->key());
    }

    public function test_dashboard_tour_payload_includes_interaction_api_fields(): void
    {
        $tour = new DashboardTour;

        $this->assertSame(TourOverlayClickBehavior::None, $tour->overlayClickBehavior());

        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertSame('.fi-user-menu-trigger', $steps[1]['element']);
        $this->assertTrue($steps[1]['allowPageInteraction']);
        $this->assertSame('click', $steps[1]['advanceOn']);

        $this->assertSame('[data-tour="member.user-menu.account"]', $steps[2]['element']);
        $this->assertSame(TourEnsure::UserMenuOpen, $steps[2]['ensure']);

        $this->assertSame('[data-tour="member.user-menu.help"]', $steps[3]['element']);

        $this->assertSame('[data-tour="member.dashboard.help"]', $steps[4]['element']);
        $this->assertTrue($steps[4]['allowPageInteraction']);
        $this->assertSame('click', $steps[4]['advanceOn']);
        $this->assertTrue($steps[4]['skipIfMissing']);

        $this->assertSame('[data-tour="member.help.auto-start"]', $steps[5]['element']);
        $this->assertSame(TourEnsure::HelpModalOpen, $steps[5]['ensure']);
    }

    public function test_make_tour_command_scaffolds_a_class(): void
    {
        $path = app_path('Tours/Member/ExampleTour.php');

        if (file_exists($path)) {
            unlink($path);
        }

        $this->artisan('make:tour', [
            'name' => 'Example',
            '--role' => 'Member',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertFileExists($path);
        $contents = file_get_contents($path);
        $this->assertIsString($contents);
        $this->assertStringContainsString('namespace App\\Tours\\Member;', $contents);
        $this->assertStringContainsString("public const KEY = 'member.example';", $contents);
        $this->assertStringContainsString('function rank(): int', $contents);
        $this->assertStringContainsString('function label(): string', $contents);
        $this->assertStringContainsString('function isAvailable(User $user, ?string $pageClass): bool', $contents);
        $this->assertStringContainsString('use App\\Tours\\TourOverlayClickBehavior;', $contents);
        $this->assertStringContainsString('function overlayClickBehavior(): TourOverlayClickBehavior', $contents);

        unlink($path);
    }

    public function test_respond_tour_is_unavailable_without_an_outstanding_invite(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => true]);
        $tour = new RespondToBookingTour;
        $registry = app(TourRegistry::class);
        $completions = app(TourCompletions::class);

        $this->assertFalse($tour->isAvailable($user, Dashboard::class));
        $this->assertInstanceOf(
            DashboardTour::class,
            $registry->nextAutoStart($user, Dashboard::class, $completions),
        );
        $this->assertSame(
            [DashboardTour::KEY, OpenTeamTour::KEY],
            $registry->unplayedForPage($user, Dashboard::class, $completions)->map->key()->all(),
        );
    }

    public function test_respond_tour_is_unavailable_when_only_a_maybe_invite_exists(): void
    {
        $user = User::factory()->teamMember()->create();
        $this->maybeInvite($user);

        $this->assertFalse((new RespondToBookingTour)->isAvailable($user, Dashboard::class));
    }

    public function test_maybe_tour_is_unavailable_without_a_maybe_invite(): void
    {
        $user = User::factory()->teamMember()->create();
        $this->outstandingInvite($user);

        $this->assertFalse((new MaybeBookingTour)->isAvailable($user, Dashboard::class));
    }

    public function test_maybe_tour_auto_starts_when_a_maybe_invite_exists(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => true]);

        foreach ([DashboardTour::KEY, RespondToBookingTour::KEY] as $key) {
            UserTourCompletion::factory()->create([
                'user_id' => $user->getKey(),
                'tour_key' => $key,
            ]);
        }

        $this->maybeInvite($user);

        $next = app(TourRegistry::class)->nextAutoStart($user, Dashboard::class, app(TourCompletions::class));

        $this->assertInstanceOf(MaybeBookingTour::class, $next);
    }

    public function test_maybe_tour_payload_targets_the_maybe_section(): void
    {
        $tour = new MaybeBookingTour;

        $this->assertSame(25, $tour->rank());

        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertNull($steps[0]['element']);
        $this->assertSame('[data-tour="member.dashboard.maybe"]', $steps[1]['element']);
        $this->assertNull($steps[2]['element']);
    }

    public function test_debrief_tour_is_unavailable_without_an_outstanding_debrief(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->assertFalse((new CompleteDebriefTour)->isAvailable($user, Dashboard::class));
    }

    public function test_debrief_tour_auto_starts_when_a_debrief_is_due(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => true]);

        foreach ([DashboardTour::KEY, RespondToBookingTour::KEY, MaybeBookingTour::KEY] as $key) {
            UserTourCompletion::factory()->create([
                'user_id' => $user->getKey(),
                'tour_key' => $key,
            ]);
        }

        $this->outstandingDebrief($user);

        $next = app(TourRegistry::class)->nextAutoStart($user, Dashboard::class, app(TourCompletions::class));

        $this->assertInstanceOf(CompleteDebriefTour::class, $next);
    }

    public function test_debrief_tour_skips_equipment_when_the_target_is_missing(): void
    {
        $tour = new CompleteDebriefTour;

        $this->assertSame(27, $tour->rank());

        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());
        $equipment = collect($steps)->firstWhere('element', '[data-tour="member.booking.debrief-equipment"]');

        $this->assertNotNull($equipment);
        $this->assertTrue($equipment['skipIfMissing']);
        $this->assertSame(TourEnsure::CompleteDebriefModalOpen, collect($steps)->firstWhere(
            'element',
            '[data-tour="member.booking.debrief-session"]',
        )['ensure']);
    }

    public function test_lead_tour_is_unavailable_without_a_suitable_led_booking(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->assertFalse((new LeadInstructorTour)->isAvailable($user, Dashboard::class));
    }

    public function test_lead_tour_is_unavailable_when_the_lead_has_no_other_attendees(): void
    {
        $lead = User::factory()->teamMember()->create();
        $team = $lead->teams()->firstOrFail();

        Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => now()->addDay()->setTime(18, 0),
                'end_at' => now()->addDay()->setTime(20, 0),
                'lead_instructor_id' => $lead->getKey(),
            ]);

        $this->assertFalse((new LeadInstructorTour)->isAvailable($lead, Dashboard::class));
    }

    public function test_lead_tour_auto_starts_when_a_suitable_led_booking_exists(): void
    {
        $lead = User::factory()->teamMember()->create(['tours_auto_start' => true]);

        foreach ([
            DashboardTour::KEY,
            RespondToBookingTour::KEY,
            MaybeBookingTour::KEY,
            CompleteDebriefTour::KEY,
        ] as $key) {
            UserTourCompletion::factory()->create([
                'user_id' => $lead->getKey(),
                'tour_key' => $key,
            ]);
        }

        $this->suitableLedBooking($lead);

        $next = app(TourRegistry::class)->nextAutoStart($lead, Dashboard::class, app(TourCompletions::class));

        $this->assertInstanceOf(LeadInstructorTour::class, $next);
    }

    public function test_lead_tour_payload_skips_optional_person_and_keys_targets(): void
    {
        $tour = new LeadInstructorTour;

        $this->assertSame(28, $tour->rank());

        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertTrue(collect($steps)->firstWhere(
            'element',
            '[data-tour="member.booking.person-qualifications"]',
        )['skipIfMissing']);
        $this->assertTrue(collect($steps)->firstWhere(
            'element',
            '[data-tour="member.booking.person-keys"]',
        )['skipIfMissing']);
        $this->assertTrue(collect($steps)->firstWhere(
            'element',
            '[data-tour="member.booking.keys"]',
        )['skipIfMissing']);
        $this->assertSame(TourEnsure::LeadPersonQualificationsTab, collect($steps)->firstWhere(
            'element',
            '[data-tour="member.booking.person-qualifications"]',
        )['ensure']);
        $this->assertSame(TourEnsure::LeadPersonVisible, collect($steps)->firstWhere(
            'element',
            '[data-tour="member.booking.lead-person"]',
        )['ensure']);

        $notes = collect($steps)->firstWhere('title', __('Lead instructor notes'));
        $this->assertNotNull($notes);
        $this->assertFalse($notes['skipIfMissing']);
    }

    public function test_respond_tour_auto_starts_when_an_outstanding_invite_exists(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => true]);

        UserTourCompletion::factory()->create([
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);

        $this->outstandingInvite($user);

        $next = app(TourRegistry::class)->nextAutoStart($user, Dashboard::class, app(TourCompletions::class));

        $this->assertInstanceOf(RespondToBookingTour::class, $next);
    }

    public function test_respond_tour_availability_on_teams_overview_scopes_to_the_tenant(): void
    {
        $user = User::factory()->teamMember()->create();
        $homeTeam = $user->teams()->firstOrFail();
        $otherTeam = Team::factory()->create();
        $otherTeam->grant($user, MembershipRole::Member);
        $this->outstandingInvite($user, $otherTeam);

        $this->actingAs($user);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($homeTeam);

        $tour = new RespondToBookingTour;

        $this->assertFalse($tour->isAvailable($user, TeamsDashboard::class));

        Filament::setTenant($otherTeam);

        $this->assertTrue($tour->isAvailable($user, TeamsDashboard::class));
    }

    public function test_help_lists_played_respond_tour_as_unavailable_without_an_invite(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);

        UserTourCompletion::factory()->create([
            'user_id' => $user->getKey(),
            'tour_key' => RespondToBookingTour::KEY,
        ]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $respond = collect($data['played'])->firstWhere('key', RespondToBookingTour::KEY);

        $this->assertNotNull($respond);
        $this->assertFalse($respond['available']);
        $this->assertSame(
            __('This tour needs a booking waiting for your response.'),
            $respond['unavailableHint'],
        );
    }

    public function test_calendar_feeds_help_offers_open_feeds_when_away_from_the_page(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $feeds = collect($data['other'])->firstWhere('key', CalendarFeedsTour::KEY);

        $this->assertNotNull($feeds);
        $this->assertFalse($feeds['available']);
        $this->assertSame(__('Open Feeds to take this tour.'), $feeds['unavailableHint']);
        $this->assertSame(__('Open Feeds'), $feeds['recoveryLabel']);
        $this->assertSame(Feeds::getUrl(panel: 'member'), $feeds['recoveryUrl']);
    }

    public function test_start_tour_is_ignored_when_respond_tour_is_unavailable(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->call('startTour', RespondToBookingTour::KEY)
            ->assertSet('activeTourKey', null);
    }

    public function test_registry_matches_respond_tour_on_member_and_teams_dashboards(): void
    {
        $registry = app(TourRegistry::class);

        $this->assertTrue(
            $registry->forPage(Dashboard::class)->contains(fn ($tour): bool => $tour->key() === RespondToBookingTour::KEY),
        );
        $this->assertTrue(
            $registry->forPage(TeamsDashboard::class)->contains(fn ($tour): bool => $tour->key() === RespondToBookingTour::KEY),
        );
    }

    public function test_respond_tour_payload_includes_interaction_targets(): void
    {
        $tour = new RespondToBookingTour;

        $this->assertSame(TourOverlayClickBehavior::None, $tour->overlayClickBehavior());
        $this->assertSame(20, $tour->rank());

        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertNull($steps[0]['element']);
        $this->assertSame('[data-tour="member.dashboard.needs-action"]', $steps[1]['element']);
        $this->assertSame('[data-tour="member.dashboard.respond"]', $steps[2]['element']);
        $this->assertTrue($steps[2]['allowPageInteraction']);
        $this->assertSame('click', $steps[2]['advanceOn']);
        $this->assertSame('[data-tour="member.dashboard.respond-choice"] .fi-dropdown-panel', $steps[3]['element']);
        $this->assertSame(TourEnsure::RespondMenuOpen, $steps[3]['ensure']);
        $this->assertNull($steps[4]['element']);
    }

    public function test_dashboard_tour_runs_on_any_page_via_account_chrome(): void
    {
        $tour = new DashboardTour;
        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertSame([], $tour->pages());
        $this->assertNull($steps[0]['page']);
        $this->assertSame('.fi-user-menu-trigger', $steps[1]['element']);
        $this->assertSame('[data-tour="member.user-menu.help"]', $steps[3]['element']);
        $this->assertTrue($steps[4]['skipIfMissing']);
    }

    public function test_dashboard_tour_appears_on_the_current_page_help_not_other_pages(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => TeamsDashboard::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $this->assertNotNull(collect($data['unplayed'])->firstWhere('key', DashboardTour::KEY));
        $this->assertNull(collect($data['other'])->firstWhere('key', DashboardTour::KEY));
    }

    public function test_inbox_tour_is_unavailable_without_unread_notices(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->assertFalse((new InboxTour)->isAvailable($user, Dashboard::class));
    }

    public function test_inbox_tour_auto_starts_on_home_when_unread_exists(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => true]);
        $team = $user->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-10 18:00:00',
            'end_at' => '2026-12-10 20:00:00',
        ]);
        $user->notify(new LeadNeededNotification($booking, null));

        foreach ([DashboardTour::KEY, RespondToBookingTour::KEY] as $key) {
            UserTourCompletion::factory()->create([
                'user_id' => $user->getKey(),
                'tour_key' => $key,
            ]);
        }

        $next = app(TourRegistry::class)->nextAutoStart($user, Dashboard::class, app(TourCompletions::class));

        $this->assertInstanceOf(InboxTour::class, $next);
        $this->assertTrue((new InboxTour)->isAvailable($user, Dashboard::class));
    }

    public function test_inbox_tour_runs_on_any_page_via_the_header_panel(): void
    {
        $tour = new InboxTour;
        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertSame([], $tour->pages());
        $this->assertNull($steps[0]['page']);
        $this->assertSame('[data-tour="member.header.inbox"]', $steps[1]['element']);
        $this->assertSame('click', $steps[1]['advanceOn']);
        $this->assertSame('[data-tour="member.header.inbox-list"]', $steps[2]['element']);
        $this->assertSame('notification-centre-open', $steps[2]['ensure']);
        $this->assertSame('[data-tour="member.header.inbox-mark-all-read"]', $steps[3]['element']);
        $this->assertNull($steps[3]['advanceOn']);
    }

    public function test_inbox_tour_appears_on_the_current_page_help_not_other_pages(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);
        $team = $user->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => '2026-12-10 18:00:00',
            'end_at' => '2026-12-10 20:00:00',
        ]);
        $user->notify(new LeadNeededNotification($booking, null));

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => NotificationSettings::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $this->assertNotNull(collect($data['unplayed'])->firstWhere('key', InboxTour::KEY));
        $this->assertNull(collect($data['other'])->firstWhere('key', InboxTour::KEY));
    }

    public function test_booking_view_tour_requires_an_eligible_booking(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->assertFalse((new BookingViewTour)->isAvailable($user, MemberListBookings::class));
        // On the view page itself, Help can run without resolving {record}.
        $this->assertTrue((new BookingViewTour)->isAvailable($user, ViewBooking::class));

        $this->outstandingInvite($user);

        $this->assertTrue((new BookingViewTour)->isAvailable($user, MemberListBookings::class));
        $this->assertSame(40, (new BookingViewTour)->rank());
        $this->assertSame(MemberListBookings::class, (new BookingViewTour)->pages()[0]);
        $this->assertContains(ViewBooking::class, (new BookingViewTour)->pages());
    }

    public function test_booking_view_tour_is_available_on_view_even_when_not_an_attendee(): void
    {
        $user = User::factory()->teamMember()->create();
        $team = $user->teams()->firstOrFail();

        $booking = Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => '2026-12-10 18:00:00',
                'end_at' => '2026-12-10 20:00:00',
            ]);

        $this->actingAs($user);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $url = ViewBooking::getUrl(panel: 'teams', tenant: $team, parameters: ['record' => $booking]);
        request()->headers->set('Referer', $url);

        // List pages still need a booking they are on.
        $this->assertFalse((new BookingViewTour)->isAvailable($user, MemberListBookings::class));
        $this->assertTrue((new BookingViewTour)->isAvailable($user, ViewBooking::class));
    }

    public function test_help_lists_open_a_booking_as_available_on_the_view_page(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => ViewBooking::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $bookingTour = collect($data['unplayed'])->firstWhere('key', BookingViewTour::KEY);

        $this->assertNotNull($bookingTour);
        $this->assertTrue($bookingTour['available']);
    }

    public function test_booking_view_tour_entry_steps_precede_the_view_steps(): void
    {
        $tour = new BookingViewTour;
        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertSame(MemberListBookings::class, $steps[0]['page']);
        $this->assertNull($steps[0]['element']);
        $this->assertSame('[data-tour="member.bookings.list"]', $steps[1]['element']);
        $this->assertSame('click', $steps[1]['advanceOn']);
        $this->assertSame(ViewBooking::class, $steps[4]['page']);
        $this->assertNull($steps[4]['element']);
        $this->assertTrue($steps[6]['skipIfMissing']);
        $this->assertTrue($steps[7]['skipIfMissing']);
        $this->assertSame(TourEnsure::RespondMenuOpen, $steps[7]['ensure']);
        $this->assertSame(TourEnsure::RespondMenuClosed, $steps[8]['ensure']);
        $this->assertTrue($steps[10]['skipIfMissing']);
        $this->assertSame([MemberListBookings::class, ListBookings::class], $tour->entryPages());
    }

    public function test_starting_a_tour_off_its_pages_does_not_mount_locally(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);
        $this->outstandingInvite($user);

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => NotificationSettings::class])
            ->call('startTour', BookingViewTour::KEY)
            ->assertSet('activeTourKey', null);
    }

    public function test_create_booking_tour_is_help_only_for_managers(): void
    {
        $member = User::factory()->teamMember()->create();
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->firstOrFail();

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($member->teams()->firstOrFail());

        $this->assertFalse((new CreateBookingTour)->isOffered($member));
        $this->assertFalse((new CreateBookingTour)->isAvailable($member, CreateBooking::class));
        $this->assertFalse((new CreateBookingTour)->autoStart());

        Filament::setTenant($team);
        $this->actingAs($manager);

        $this->assertTrue((new CreateBookingTour)->isOffered($manager));
        $this->assertTrue((new CreateBookingTour)->isAvailable($manager, CreateBooking::class));
        $this->assertSame(50, (new CreateBookingTour)->rank());

        $createSteps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new CreateBookingTour)->steps(),
        );
        $this->assertSame('[data-tour="teams.booking.activity-label-toggle"]', $createSteps[2]['element']);
        $this->assertSame('click', $createSteps[2]['advanceOn']);
        $this->assertSame('[data-tour="teams.booking.activity-label"]', $createSteps[3]['element']);
        $this->assertSame(TourEnsure::BookingActivityLabelOpen, $createSteps[3]['ensure']);
        $this->assertStringContainsString('Private address', $createSteps[5]['description']);
    }

    public function test_pass_key_tour_is_unavailable_without_a_passable_key(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->assertFalse((new PassKeyTour)->isOffered($user));
        $this->assertFalse((new PassKeyTour)->isAvailable($user, ListKeys::class));
        $this->assertSame([ListKeys::class, TeamsListKeys::class], (new PassKeyTour)->pages());
        $this->assertSame(60, (new PassKeyTour)->rank());
    }

    public function test_pass_key_tour_closes_the_pass_modal_on_the_done_step(): void
    {
        $steps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new PassKeyTour)->steps(),
        );

        $this->assertSame(TourEnsure::PassModalOpen, $steps[3]['ensure']);
        $this->assertTrue($steps[3]['softModal']);
        $this->assertSame(TourStep::FilamentModalWindow, $steps[3]['element']);
        $this->assertSame(TourEnsure::ModalClosed, $steps[4]['ensure']);
    }

    public function test_help_open_page_for_pass_key_tour_uses_member_keys_not_teams_keys(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);
        $team = $user->teams()->firstOrFail();
        Key::factory()->heldBy($user)->create();

        $this->actingAs($user);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => TeamsDashboard::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $passKey = collect($data['other'])->firstWhere('key', PassKeyTour::KEY);

        $this->assertNotNull($passKey);
        $this->assertSame(ListKeys::getUrl(panel: 'member'), $passKey['url']);
        $this->assertStringNotContainsString('/teams/', (string) $passKey['url']);
    }

    public function test_pass_key_tour_is_available_on_teams_keys_list_when_passable(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->firstOrFail();
        $activity = Activity::factory()->create();
        $venue = Venue::factory()->create();
        $team->activities()->sync([$activity->getKey()]);
        $team->venues()->sync([$venue->getKey()]);
        $lock = Lock::factory()->requiredFor($activity, $venue)->create();
        Key::factory()->heldBy($manager)->unlocks($lock)->create();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $tour = new PassKeyTour;

        $this->assertTrue($tour->isOffered($manager));
        $this->assertTrue($tour->isAvailable($manager, TeamsListKeys::class));
        $this->assertTrue($tour->isAvailable($manager, ListKeys::class));
        $this->assertContains(TeamsListKeys::class, $tour->pages());
        $this->assertSame(ListKeys::class, $tour->pages()[0]);
    }

    public function test_setup_tours_are_help_only_for_managers(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->firstOrFail();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $this->assertTrue((new ActivitiesTour)->isAvailable($manager, ListActivities::class));
        $this->assertFalse((new ActivitiesTour)->autoStart());
        $this->assertTrue((new VenuesTour)->isAvailable($manager, ListVenues::class));
        $this->assertFalse((new VenuesTour)->autoStart());
        $this->assertSame(70, (new ActivitiesTour)->rank());
        $this->assertSame(80, (new VenuesTour)->rank());
    }

    public function test_setup_tour_copy_matches_header_action_labels(): void
    {
        $manager = User::factory()->teamManager()->create();
        $this->actingAs($manager);

        $activitySteps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new ActivitiesTour)->steps(),
        );
        $this->assertSame(__('Add an activity'), $activitySteps[1]['title']);
        $this->assertStringContainsString('Add an activity', $activitySteps[1]['description']);
        $this->assertSame(__('Need something else?'), $activitySteps[3]['title']);
        $this->assertStringContainsString('site admin', $activitySteps[3]['description']);
        $this->assertSame('[data-tour="teams.activities.default-audience"]', $activitySteps[5]['element']);
        $this->assertTrue($activitySteps[5]['skipIfMissing']);

        $admin = User::factory()->systemAdmin()->create();
        $this->actingAs($admin);
        $adminActivitySteps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new ActivitiesTour)->steps(),
        );
        $this->assertSame(__('Give an activity'), $adminActivitySteps[1]['title']);
        $this->assertNull(
            collect($adminActivitySteps)->firstWhere('title', __('Need something else?')),
        );
        $this->assertSame('[data-tour="teams.activities.default-audience"]', $adminActivitySteps[4]['element']);

        $this->actingAs($manager);
        $managerVenueTour = new VenuesTour;
        $managerVenueSteps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            $managerVenueTour->steps(),
        );
        $this->assertSame([ListVenues::class], $managerVenueTour->pages());
        $this->assertSame(__('Shared venues'), $managerVenueSteps[1]['title']);
        $this->assertStringContainsString('similar-venues', $managerVenueSteps[1]['description']);
        $this->assertStringContainsString('New venue', $managerVenueSteps[1]['description']);
        $this->assertSame(__('New venue'), $managerVenueSteps[3]['title']);
        $this->assertNull($managerVenueSteps[3]['advanceOn']);
        $this->assertStringContainsString('New venue', $managerVenueSteps[3]['description']);
        $this->assertStringContainsString('wizard', $managerVenueSteps[3]['description']);
        $this->assertNull(
            collect($managerVenueSteps)->firstWhere('element', '[data-tour="teams.venues.give"]'),
        );

        $this->actingAs($admin);
        $adminVenueSteps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new VenuesTour)->steps(),
        );
        $this->assertSame(__('Give a venue'), $adminVenueSteps[1]['title']);
        $this->assertTrue($adminVenueSteps[2]['softModal']);
        $this->assertSame(TourEnsure::GiveVenueModalOpen, $adminVenueSteps[2]['ensure']);
        $this->assertSame(__('New venue'), $adminVenueSteps[4]['title']);
        $this->assertNull($adminVenueSteps[4]['advanceOn']);
    }

    public function test_registry_includes_the_new_catalogue_tours(): void
    {
        $keys = app(TourRegistry::class)->all()->map->key()->all();

        $this->assertSame([
            DashboardTour::KEY,
            OpenTeamTour::KEY,
            RespondToBookingTour::KEY,
            MaybeBookingTour::KEY,
            RespondToTaskTour::KEY,
            CompleteDebriefTour::KEY,
            LeadInstructorTour::KEY,
            InboxTour::KEY,
            BookingViewTour::KEY,
            CreateBookingTour::KEY,
            InviteBookingPeopleTour::KEY,
            ManageBookingAttendanceTour::KEY,
            PassKeyTour::KEY,
            InviteTeamMembersTour::KEY,
            LogbookTour::KEY,
            ActivitiesTour::KEY,
            EquipmentSetsTour::KEY,
            OrganiseEquipmentSetsTour::KEY,
            VenuesTour::KEY,
            MerchandiseShopTour::KEY,
            MerchandiseCatalogueTour::KEY,
            MerchandiseOrderReviewTour::KEY,
            MerchandiseBackordersTour::KEY,
            MerchandiseGoodsInTour::KEY,
            MerchandisePickingTour::KEY,
            MerchandiseStockTour::KEY,
            CalendarFeedsTour::KEY,
            AvatarTour::KEY,
        ], $keys);
    }

    public function test_open_team_tour_is_offered_when_the_user_belongs_to_a_team(): void
    {
        $member = User::factory()->teamMember()->create();
        $outsider = User::factory()->create();

        $this->assertTrue((new OpenTeamTour)->isOffered($member));
        $this->assertFalse((new OpenTeamTour)->isOffered($outsider));
        $this->assertTrue((new OpenTeamTour)->isAvailable($member, Dashboard::class));
        $this->assertFalse((new OpenTeamTour)->isAvailable($outsider, Dashboard::class));
        $this->assertFalse((new OpenTeamTour)->autoStart());
        $this->assertSame(15, (new OpenTeamTour)->rank());
        $this->assertSame([Dashboard::class, TeamsDashboard::class], (new OpenTeamTour)->entryPages());
    }

    public function test_open_team_tour_hands_off_from_home_to_team_overview(): void
    {
        $tour = new OpenTeamTour;
        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertSame(Dashboard::class, $steps[0]['page']);
        $this->assertSame('[data-tour="member.dashboard.my-teams"]', $steps[1]['element']);
        $this->assertSame('[data-tour="member.dashboard.team-open"]', $steps[2]['element']);
        $this->assertSame('click', $steps[2]['advanceOn']);
        $this->assertSame(TeamsDashboard::class, $steps[3]['page']);
        $this->assertNull($steps[3]['element']);
        $this->assertSame('[data-tour="teams.nav.home"]', $steps[4]['element']);
    }

    public function test_logbook_tour_is_available_when_a_session_is_outstanding(): void
    {
        $user = User::factory()->teamMember()->create();
        $team = $user->teams()->firstOrFail();

        $this->assertTrue((new LogbookTour)->isOffered($user));
        $this->assertFalse((new LogbookTour)->isAvailable($user, Dashboard::class));
        $this->assertFalse((new LogbookTour)->isAvailable($user, Logbook::class));

        $booking = Booking::factory()->forTeam($team)->confirmed()->create([
            'start_at' => now()->subHours(4),
            'end_at' => now()->subHours(2),
        ]);
        $booking->attendees()->attach($user->getKey(), [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $this->assertTrue((new LogbookTour)->isAvailable($user, Logbook::class));
        $this->assertSame(
            'This tour needs an accepted session waiting on your logbook.',
            (new LogbookTour)->unavailableHint($user, Logbook::class),
        );
        $this->assertSame(68, (new LogbookTour)->rank());
        $this->assertSame([Logbook::class], (new LogbookTour)->pages());
    }

    public function test_logbook_tour_walks_outstanding_add_ignore_and_export(): void
    {
        $steps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new LogbookTour)->steps(),
        );

        $this->assertSame(Logbook::class, $steps[0]['page']);
        $this->assertSame('[data-tour="member.logbook.outstanding"]', $steps[1]['element']);
        $this->assertFalse($steps[1]['skipIfMissing']);
        $this->assertSame('[data-tour="member.logbook.add"]', $steps[2]['element']);
        $this->assertSame('click', $steps[2]['advanceOn']);
        $this->assertFalse($steps[2]['skipIfMissing']);
        $this->assertTrue($steps[3]['softModal']);
        $this->assertSame(TourEnsure::LogbookAddModalOpen, $steps[3]['ensure']);
        $this->assertSame('[data-tour="member.logbook.ignore"]', $steps[4]['element']);
        $this->assertSame(TourEnsure::ModalClosed, $steps[4]['ensure']);
        $this->assertFalse($steps[4]['skipIfMissing']);
        $this->assertTrue($steps[5]['softModal']);
        $this->assertSame(TourEnsure::LogbookIgnoreModalOpen, $steps[5]['ensure']);
        $this->assertSame('[data-tour="member.logbook.saved"]', $steps[6]['element']);
        $this->assertSame('[data-tour="member.logbook.add-session"]', $steps[7]['element']);
        $this->assertTrue($steps[8]['softModal']);
        $this->assertSame(TourEnsure::LogbookAddSessionModalOpen, $steps[8]['ensure']);
        $this->assertSame('[data-tour="member.logbook.export"]', $steps[9]['element']);
        $this->assertSame(TourEnsure::ModalClosed, $steps[9]['ensure']);
    }

    public function test_task_respond_tour_is_available_with_an_outstanding_task_invite(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => true]);
        $team = $user->teams()->firstOrFail();
        $team->forceFill([
            'features' => array_merge($team->features ?? [], [
                TeamFeature::Tasks->value => true,
            ]),
        ])->save();

        $this->assertFalse((new RespondToTaskTour)->isAvailable($user, Dashboard::class));

        $task = Task::factory()->forTeam($team)->create();
        TaskAttendance::query()->create([
            'task_id' => $task->getKey(),
            'user_id' => $user->getKey(),
            'status' => TaskAttendeeStatus::NeedsAction,
        ]);

        $this->assertTrue((new RespondToTaskTour)->isAvailable($user, Dashboard::class));
        $this->assertTrue((new RespondToTaskTour)->autoStart());
        $this->assertSame(26, (new RespondToTaskTour)->rank());
        $this->assertStringContainsString(
            "you've been asked to complete a task",
            (new RespondToTaskTour)->steps()[0]->description,
        );
    }

    public function test_manager_invite_tours_are_help_only_and_role_gated(): void
    {
        $member = User::factory()->teamMember()->create();
        $manager = User::factory()->teamManager()->create();

        $this->assertFalse((new InviteBookingPeopleTour)->isOffered($member));
        $this->assertTrue((new InviteBookingPeopleTour)->isOffered($manager));
        $this->assertFalse((new InviteBookingPeopleTour)->autoStart());

        $this->assertFalse((new InviteTeamMembersTour)->isOffered($member));
        $this->assertTrue((new InviteTeamMembersTour)->isOffered($manager));
        $this->assertFalse((new InviteTeamMembersTour)->autoStart());

        $this->assertFalse((new ManageBookingAttendanceTour)->isOffered($member));
        $this->assertTrue((new ManageBookingAttendanceTour)->isOffered($manager));
        $this->assertFalse((new ManageBookingAttendanceTour)->autoStart());
        $this->assertSame(56, (new ManageBookingAttendanceTour)->rank());

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($manager->teams()->firstOrFail());

        $this->assertTrue((new InviteBookingPeopleTour)->isAvailable($manager, ViewBooking::class));
        $this->assertTrue((new InviteTeamMembersTour)->isAvailable($manager, ListMembers::class));
    }

    public function test_attendance_tour_needs_another_attendee_on_the_booking(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->firstOrFail();
        $other = User::factory()->teamMember($team)->create();

        $solo = Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => '2026-12-10 18:00:00',
                'end_at' => '2026-12-10 20:00:00',
            ]);

        $solo->attendees()->attach($manager->getKey(), [
            'status' => BookingAttendeeStatus::Accepted->value,
        ]);

        $shared = Booking::factory()
            ->forTeam($team)
            ->confirmed()
            ->create([
                'start_at' => '2026-12-11 18:00:00',
                'end_at' => '2026-12-11 20:00:00',
            ]);

        $shared->attendees()->attach([
            $manager->getKey() => ['status' => BookingAttendeeStatus::Accepted->value],
            $other->getKey() => ['status' => BookingAttendeeStatus::NeedsAction->value],
        ]);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $this->get(ViewBooking::getUrl(
            ['record' => $solo],
            panel: 'teams',
            tenant: $team,
        ))->assertOk();

        $tour = new ManageBookingAttendanceTour;

        $this->assertFalse($tour->isAvailable($manager, ViewBooking::class));
        $this->assertSame(
            __('This tour needs another person on the booking.'),
            $tour->unavailableHint($manager, ViewBooking::class),
        );
        $this->assertSame(
            ViewBooking::getUrl(['record' => $shared], panel: 'teams', tenant: $team),
            $tour->recoveryUrl($manager, ViewBooking::class),
        );

        UserTourCompletion::factory()->create([
            'user_id' => $manager->getKey(),
            'tour_key' => ManageBookingAttendanceTour::KEY,
        ]);

        $component = Livewire::actingAs($manager)
            ->test(TourHost::class, ['pageClassOverride' => ViewBooking::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());
        $row = collect($data['played'])->firstWhere('key', ManageBookingAttendanceTour::KEY);

        $this->assertNotNull($row);
        $this->assertFalse($row['available']);
        $this->assertSame(__('This tour needs another person on the booking.'), $row['unavailableHint']);
        $this->assertSame(__('Open booking'), $row['recoveryLabel']);
        $this->assertSame(
            ViewBooking::getUrl(['record' => $shared], panel: 'teams', tenant: $team),
            $row['recoveryUrl'],
        );

        $this->get(ViewBooking::getUrl(
            ['record' => $shared],
            panel: 'teams',
            tenant: $team,
        ))->assertOk();

        $this->assertTrue($tour->isAvailable($manager, ViewBooking::class));
    }

    public function test_equipment_organisation_tour_needs_two_groups_and_three_sets(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->firstOrFail();
        $team->enableFeature(TeamFeature::Debrief);
        $team->save();

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $this->assertTrue((new EquipmentSetsTour)->isAvailable($manager, ManageEquipmentSets::class));
        $this->assertFalse((new OrganiseEquipmentSetsTour)->isAvailable($manager, ManageEquipmentSets::class));

        $first = EquipmentSetGroup::ensureDefaultFor($team);
        $second = EquipmentSetGroup::query()->create([
            'team_id' => $team->getKey(),
            'label' => 'Camping',
            'rank' => EquipmentSetGroup::nextRankFor($team),
        ]);

        foreach (['Harnesses', 'Helmets', 'Tents'] as $index => $name) {
            EquipmentSet::query()->create([
                'team_id' => $team->getKey(),
                'equipment_set_group_id' => ($index < 2 ? $first : $second)->getKey(),
                'name' => $name,
            ]);
        }

        $this->assertTrue((new OrganiseEquipmentSetsTour)->isAvailable($manager, ManageEquipmentSets::class));
        $this->assertFalse((new OrganiseEquipmentSetsTour)->autoStart());
    }

    public function test_calendar_feeds_tour_is_help_only_on_the_feeds_page(): void
    {
        $user = User::factory()->teamMember()->create();

        $this->assertTrue((new CalendarFeedsTour)->isOffered($user));
        $this->assertFalse((new CalendarFeedsTour)->autoStart());
        $this->assertFalse((new CalendarFeedsTour)->isAvailable($user, Dashboard::class));
        $this->assertTrue((new CalendarFeedsTour)->isAvailable($user, Feeds::class));
        $this->assertSame(90, (new CalendarFeedsTour)->rank());
    }

    public function test_shop_tour_mentions_manager_help_only_to_managers_of_the_team(): void
    {
        $team = Team::factory()->withShop()->create();
        $member = User::factory()->teamMember($team)->create();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $memberDone = collect((new MerchandiseShopTour)->steps())->last()->description;

        $this->assertStringContainsString('Track progress', $memberDone);
        $this->assertStringNotContainsString('reviewing and fulfilling', $memberDone);

        $this->actingAs($manager);
        $managerDone = collect((new MerchandiseShopTour)->steps())->last()->description;

        $this->assertStringContainsString('reviewing and fulfilling shop orders as a manager', $managerDone);
    }

    public function test_merchandise_tours_are_shop_gated_and_auto_start_when_available(): void
    {
        $memberTeam = Team::factory()->create();
        $managerTeam = Team::factory()->create();
        $member = User::factory()->teamMember($memberTeam)->create();
        $manager = User::factory()->teamManager($managerTeam)->create();

        $this->assertFalse((new MerchandiseShopTour)->isOffered($member));
        $this->assertFalse((new MerchandiseCatalogueTour)->isOffered($manager));
        $this->assertFalse((new MerchandiseOrderReviewTour)->isOffered($manager));
        $this->assertFalse((new MerchandiseBackordersTour)->isOffered($manager));
        $this->assertFalse((new MerchandiseGoodsInTour)->isOffered($manager));
        $this->assertFalse((new MerchandisePickingTour)->isOffered($manager));
        $this->assertFalse((new MerchandiseStockTour)->isOffered($manager));

        $memberTeam->forceFill([
            'features' => array_merge($memberTeam->features ?? [], [
                TeamFeature::Shop->value => true,
            ]),
        ])->save();
        $managerTeam->forceFill([
            'features' => array_merge($managerTeam->features ?? [], [
                TeamFeature::Shop->value => true,
            ]),
        ])->save();
        $member->refresh();
        $manager->refresh();

        $this->assertTrue((new MerchandiseShopTour)->isOffered($member));
        $this->assertTrue((new MerchandiseCatalogueTour)->isOffered($manager));
        $this->assertTrue((new MerchandiseOrderReviewTour)->isOffered($manager));
        $this->assertTrue((new MerchandiseBackordersTour)->isOffered($manager));
        $this->assertTrue((new MerchandiseGoodsInTour)->isOffered($manager));
        $this->assertTrue((new MerchandisePickingTour)->isOffered($manager));
        $this->assertTrue((new MerchandiseStockTour)->isOffered($manager));
        $this->assertFalse((new MerchandiseCatalogueTour)->isOffered($member));

        $this->assertTrue((new MerchandiseShopTour)->autoStart());
        $this->assertTrue((new MerchandiseCatalogueTour)->autoStart());
        $this->assertTrue((new MerchandiseOrderReviewTour)->autoStart());
        $this->assertTrue((new MerchandiseBackordersTour)->autoStart());
        $this->assertTrue((new MerchandiseGoodsInTour)->autoStart());
        $this->assertTrue((new MerchandisePickingTour)->autoStart());
        $this->assertTrue((new MerchandiseStockTour)->autoStart());
        $this->assertSame(81, (new MerchandiseShopTour)->rank());
        $this->assertSame(82, (new MerchandiseCatalogueTour)->rank());
        $this->assertSame(83, (new MerchandiseOrderReviewTour)->rank());
        $this->assertSame(84, (new MerchandiseBackordersTour)->rank());
        $this->assertSame(85, (new MerchandiseGoodsInTour)->rank());
        $this->assertSame(86, (new MerchandisePickingTour)->rank());
        $this->assertSame(87, (new MerchandiseStockTour)->rank());
        $this->assertSame(90, (new CalendarFeedsTour)->rank());

        $this->actingAs($member);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($memberTeam);

        $this->assertFalse((new MerchandiseShopTour)->isAvailable($member, ListMerchandiseShops::class));
        $this->assertSame(
            __('This tour needs something for sale in the shop.'),
            (new MerchandiseShopTour)->unavailableHint($member, ListMerchandiseShops::class),
        );
        $this->assertSame(__('Open shop'), (new MerchandiseShopTour)->recoveryLabel());

        MerchandiseItem::factory()->for($memberTeam)->create();

        $this->assertTrue((new MerchandiseShopTour)->isAvailable($member, ListMerchandiseShops::class));
        $this->assertSame([
            ListMerchandiseShops::class,
            ViewMerchandiseShop::class,
            ListMerchandiseBasketLines::class,
        ], (new MerchandiseShopTour)->pages());

        $this->actingAs($manager);
        Filament::setTenant($managerTeam);

        $this->assertTrue((new MerchandiseCatalogueTour)->isAvailable($manager, ListMerchandiseItems::class));
        $this->assertSame([
            ListMerchandiseItems::class,
            CreateMerchandiseItem::class,
        ], (new MerchandiseCatalogueTour)->pages());
        $this->assertSame(__('New item'), (new MerchandiseCatalogueTour)->recoveryLabel());

        $this->assertFalse((new MerchandiseStockTour)->isAvailable($manager, ListMerchandiseItems::class));
        $this->assertSame(
            __('This tour needs a merchandise item to adjust stock.'),
            (new MerchandiseStockTour)->unavailableHint($manager, ListMerchandiseItems::class),
        );

        $supplier = MerchandiseSupplier::factory()->for($managerTeam)->create();
        $item = MerchandiseItem::factory()->for($managerTeam)->create([
            'merchandise_supplier_id' => $supplier->getKey(),
        ]);
        $variant = $item->variants()->firstOrFail();
        $variant->update(['stock_quantity' => 0]);

        $this->assertTrue((new MerchandiseStockTour)->isAvailable($manager, ListMerchandiseItems::class));
        $this->assertSame([
            EditMerchandiseItem::class,
            ListMerchandiseItems::class,
        ], (new MerchandiseStockTour)->pages());
        $this->assertSame(__('Open stock'), (new MerchandiseStockTour)->recoveryLabel());
        $this->assertStringContainsString(
            '/merchandise-items/'.$item->getKey().'/edit',
            (string) (new MerchandiseStockTour)->recoveryUrl($manager, ListMerchandiseItems::class),
        );

        $this->assertFalse((new MerchandiseOrderReviewTour)->isAvailable($manager, ListMerchandiseOrders::class));
        $this->assertSame(
            __('This tour needs a shop order waiting for review.'),
            (new MerchandiseOrderReviewTour)->unavailableHint($manager, ListMerchandiseOrders::class),
        );

        $order = MerchandiseOrder::factory()->for($managerTeam)->for($member)->create();
        MerchandiseOrderLine::factory()->for($order, 'order')->create([
            'merchandise_item_id' => $item->getKey(),
            'merchandise_item_variant_id' => $variant->getKey(),
            'item_title' => $item->title,
            'variant_label' => $variant->label,
            'quantity' => 1,
        ]);

        $this->assertTrue((new MerchandiseOrderReviewTour)->isAvailable($manager, ListMerchandiseOrders::class));
        $this->assertStringContainsString(
            '/orders/'.$order->getKey(),
            (string) (new MerchandiseOrderReviewTour)->recoveryUrl($manager, ListMerchandiseOrders::class),
        );
        $this->assertSame(__('Open order'), (new MerchandiseOrderReviewTour)->recoveryLabel());

        $reviewSteps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new MerchandiseOrderReviewTour)->steps(),
        );
        $newOrdersSteps = collect($reviewSteps)->filter(
            fn (array $step): bool => ($step['element'] ?? null) === '[data-tour="teams.merchandise.shop-attention-new-orders"]',
        )->values();
        $this->assertCount(2, $newOrdersSteps);
        $this->assertSame(ManagerDashboard::class, $newOrdersSteps[0]['page'] ?? null);
        $this->assertSame('click', $newOrdersSteps[0]['advanceOn'] ?? null);
        $this->assertSame(ListMerchandiseOrders::class, $newOrdersSteps[1]['page'] ?? null);
        $this->assertSame('orders-review-filters-needed', $newOrdersSteps[1]['ensure'] ?? null);
        $this->assertSame('click', $newOrdersSteps[1]['advanceOn'] ?? null);

        $acceptModal = collect($reviewSteps)->first(
            fn (array $step): bool => ($step['ensure'] ?? null) === 'merchandise-accept-modal-open',
        );
        $this->assertNotNull($acceptModal);
        $this->assertTrue($acceptModal['softModal'] ?? false);
        $this->assertSame(TourStep::FilamentModalWindow, $acceptModal['element'] ?? null);

        $basketShortcut = collect((new MerchandiseShopTour)->steps())
            ->map(fn (TourStep $step): array => $step->toArray())
            ->first(fn (array $step): bool => ($step['element'] ?? null) === '[data-tour="teams.shop.basket-icon"]');
        $this->assertNotNull($basketShortcut);
        $this->assertTrue($basketShortcut['navbarShortcut'] ?? false);
        $this->assertSame('navbar-shortcut-ready', $basketShortcut['ensure'] ?? null);
        $this->assertSame('click', $basketShortcut['advanceOn'] ?? null);

        $this->assertFalse((new MerchandiseBackordersTour)->isAvailable($manager, ManageMerchandiseBackorders::class));
        $this->assertSame(
            __('This tour needs an accepted order that still needs ordering from a supplier.'),
            (new MerchandiseBackordersTour)->unavailableHint($manager, ManageMerchandiseBackorders::class),
        );
        $this->assertFalse((new MerchandiseGoodsInTour)->isAvailable($manager, MerchandiseGoodsIn::class));
        $this->assertSame(
            __('This tour needs a sent supplier order with lines still awaiting arrival.'),
            (new MerchandiseGoodsInTour)->unavailableHint($manager, MerchandiseGoodsIn::class),
        );
        $this->assertFalse((new MerchandisePickingTour)->isAvailable($manager, MerchandisePicking::class));
        $this->assertSame(
            __('This tour needs an accepted order with items ready to hand over.'),
            (new MerchandisePickingTour)->unavailableHint($manager, MerchandisePicking::class),
        );

        $order->forceFill([
            'status' => MerchandiseOrderStatus::Accepted,
            'accepted_at' => now(),
        ])->save();

        $this->assertTrue((new MerchandiseBackordersTour)->isAvailable($manager, ManageMerchandiseBackorders::class));
        $this->assertFalse((new MerchandiseGoodsInTour)->isAvailable($manager, MerchandiseGoodsIn::class));
        $this->assertFalse((new MerchandisePickingTour)->isAvailable($manager, MerchandisePicking::class));
        $this->assertSame(__('Open backorders'), (new MerchandiseBackordersTour)->recoveryLabel());

        $backorderSteps = array_map(
            fn (TourStep $step): array => $step->toArray(),
            (new MerchandiseBackordersTour)->steps(),
        );
        $this->assertSame(
            '[data-tour="teams.merchandise.backorders.supplier"]',
            $backorderSteps[1]['element'] ?? null,
        );
        $this->assertSame(
            'merchandise-backorders-board-ready',
            $backorderSteps[2]['ensure'] ?? null,
        );
        $this->assertSame(
            'merchandise-send-backorder-modal-open',
            collect($backorderSteps)->first(
                fn (array $step): bool => ($step['softModal'] ?? false) === true,
            )['ensure'] ?? null,
        );

        $variant->update(['stock_quantity' => 5]);
        $this->assertFalse((new MerchandiseBackordersTour)->isAvailable($manager, ManageMerchandiseBackorders::class));
        $this->assertFalse((new MerchandiseGoodsInTour)->isAvailable($manager, MerchandiseGoodsIn::class));
        $this->assertTrue((new MerchandisePickingTour)->isAvailable($manager, MerchandisePicking::class));
        $this->assertSame(__('Open picking'), (new MerchandisePickingTour)->recoveryLabel());
    }
}
