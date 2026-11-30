<?php

namespace Tests\Feature;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Tours\TourHost;
use App\Models\User;
use App\Models\UserTourCompletion;
use App\Tours\Member\DashboardTour;
use App\Tours\TourCompletions;
use App\Tours\TourRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ToursTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
        app(TourRegistry::class)->setTours([
            DashboardTour::class,
        ]);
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

        unlink($path);
    }
}
