<?php

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Pages\NotificationSettings;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboard;
use App\Filament\Tours\TourHost;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Models\UserTourCompletion;
use App\Tours\Member\DashboardTour;
use App\Tours\Member\RespondToBookingTour;
use App\Tours\TourCompletions;
use App\Tours\TourEnsure;
use App\Tours\TourRegistry;
use App\Tours\TourStep;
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
        app(TourRegistry::class)->setTours([
            DashboardTour::class,
            RespondToBookingTour::class,
        ]);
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
        $this->assertTrue($registry->otherTours($user, $component->get('pageClass'))->isEmpty());
    }

    public function test_other_page_tours_in_help_include_finished_state_for_start_vs_replay(): void
    {
        $user = User::factory()->create(['tours_auto_start' => false]);

        UserTourCompletion::factory()->create([
            'user_id' => $user->getKey(),
            'tour_key' => DashboardTour::KEY,
        ]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => NotificationSettings::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $home = collect($data['other'])->firstWhere('key', DashboardTour::KEY);

        $this->assertNotNull($home);
        $this->assertTrue($home['finished']);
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
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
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

    public function test_toggling_auto_start_persists_on_the_user(): void
    {
        $user = User::factory()->create(['tours_auto_start' => true]);

        Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => Dashboard::class])
            ->set('toursAutoStart', false);

        $this->assertFalse($user->fresh()->tours_auto_start);
    }

    public function test_registry_orders_tours_by_rank_then_key(): void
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

        $this->assertSame('none', $tour->overlayClickBehavior());

        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertSame('.fi-user-menu-trigger', $steps[1]['element']);
        $this->assertTrue($steps[1]['allowPageInteraction']);
        $this->assertSame('click', $steps[1]['advanceOn']);

        $this->assertSame('[data-tour="member.user-menu.profile"]', $steps[2]['element']);
        $this->assertSame(TourEnsure::UserMenuOpen, $steps[2]['ensure']);

        $this->assertSame('[data-tour="member.user-menu.notifications"]', $steps[3]['element']);
        $this->assertSame('[data-tour="member.user-menu.help"]', $steps[4]['element']);

        $this->assertSame('[data-tour="member.dashboard.help"]', $steps[5]['element']);
        $this->assertTrue($steps[5]['allowPageInteraction']);
        $this->assertSame('click', $steps[5]['advanceOn']);

        $this->assertSame('[data-tour="member.help.auto-start"]', $steps[6]['element']);
        $this->assertSame(TourEnsure::HelpModalOpen, $steps[6]['ensure']);
    }

    public function test_tour_step_resolves_data_tour_keys_and_raw_selectors(): void
    {
        $keyed = TourStep::make('member.example', 'Title', 'Body')->toArray();
        $raw = TourStep::make('.fi-example', 'Title', 'Body')->toArray();

        $this->assertSame('[data-tour="member.example"]', $keyed['element']);
        $this->assertSame('.fi-example', $raw['element']);
    }

    public function test_make_tour_command_scaffolds_a_class(): void
    {
        $path = app_path('Tours/Member/ExampleTour.php');

        if (file_exists($path)) {
            unlink($path);
        }

        $this->artisan('make:tour', ['name' => 'Member/ExampleTour'])
            ->assertSuccessful();

        $this->assertFileExists($path);
        $contents = file_get_contents($path);
        $this->assertIsString($contents);
        $this->assertStringContainsString("public const KEY = 'member.example';", $contents);
        $this->assertStringContainsString('function rank(): int', $contents);
        $this->assertStringContainsString('function label(): string', $contents);
        $this->assertStringContainsString('function isAvailable(User $user, ?string $pageClass): bool', $contents);
        $this->assertStringContainsString('function overlayClickBehavior(): string', $contents);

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
            [DashboardTour::KEY],
            $registry->unplayedForPage($user, Dashboard::class, $completions)->map->key()->all(),
        );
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

    public function test_registry_merges_tours_from_register_tours(): void
    {
        $registry = app(TourRegistry::class);
        $registry->setTours([DashboardTour::class]);
        $registry->registerTours([RespondToBookingTour::class]);
        $registry->registerTours([DashboardTour::class]);

        $keys = $registry->all()->map->key()->all();

        $this->assertContains(DashboardTour::KEY, $keys);
        $this->assertContains(RespondToBookingTour::KEY, $keys);
        $this->assertCount(2, $keys);
    }

    public function test_respond_tour_payload_includes_interaction_targets(): void
    {
        $tour = new RespondToBookingTour;

        $this->assertSame('none', $tour->overlayClickBehavior());
        $this->assertSame(20, $tour->rank());

        $steps = array_map(fn (TourStep $step): array => $step->toArray(), $tour->steps());

        $this->assertNull($steps[0]['element']);
        $this->assertSame('[data-tour="member.dashboard.needs-response"]', $steps[1]['element']);
        $this->assertSame('[data-tour="member.dashboard.respond"]', $steps[2]['element']);
        $this->assertTrue($steps[2]['allowPageInteraction']);
        $this->assertSame('click', $steps[2]['advanceOn']);
        $this->assertSame('[data-tour="member.dashboard.respond-choice"] .fi-dropdown-panel', $steps[3]['element']);
        $this->assertSame(TourEnsure::RespondMenuOpen, $steps[3]['ensure']);
        $this->assertNull($steps[4]['element']);
    }

    public function test_teams_help_lists_home_tour_under_other_pages(): void
    {
        $user = User::factory()->teamMember()->create(['tours_auto_start' => false]);

        $component = Livewire::actingAs($user)
            ->test(TourHost::class, ['pageClassOverride' => TeamsDashboard::class]);

        $method = new ReflectionMethod(TourHost::class, 'helpViewData');
        $data = $method->invoke($component->instance());

        $home = collect($data['other'])->firstWhere('key', DashboardTour::KEY);

        $this->assertNotNull($home);
        $this->assertTrue($home['available']);
        $this->assertNotNull($home['url']);
    }
}
