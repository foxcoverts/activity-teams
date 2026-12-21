<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Help\HelpResource;
use App\Filament\Help\Pages\ListHelp;
use App\Filament\Help\Pages\ViewHelp;
use App\Filament\Member\Pages\Dashboard;
use App\Models\User;
use App\Tours\Attendee\RespondToBookingTour;
use App\Tours\Manager\ActivitiesTour;
use App\Tours\RegisteredTours;
use App\Tours\TourRegistry;
use App\Tours\User\DashboardTour;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Tests\TestCase;

final class HelpResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
        resolve(TourRegistry::class)->setTours(RegisteredTours::all());
    }

    public function test_member_can_open_help_list(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->get(HelpResource::getUrl(panel: 'member'))
            ->assertOk();

        Livewire::actingAs($user)
            ->test(ListHelp::class)
            ->assertOk()
            ->assertSeeText(__('Your home'));
    }

    public function test_member_can_view_an_offered_tour(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->get(HelpResource::getUrl('view', ['record' => DashboardTour::KEY], panel: 'member'))
            ->assertOk()
            ->assertSeeText(__('Your home'));
    }

    public function test_unknown_tour_key_is_not_found(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->get(HelpResource::getUrl('view', ['record' => 'missing.tour'], panel: 'member'))
            ->assertNotFound();
    }

    public function test_not_offered_tour_is_forbidden(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member);

        $this->assertFalse((new ActivitiesTour)->isOffered($member));

        $this->get(HelpResource::getUrl('view', ['record' => ActivitiesTour::KEY], panel: 'member'))
            ->assertForbidden();
    }

    public function test_unavailable_tour_view_shows_hint(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->withHeader('Referer', Dashboard::getUrl(panel: 'member'))
            ->get(HelpResource::getUrl('view', ['record' => RespondToBookingTour::KEY], panel: 'member'))
            ->assertOk()
            ->assertSeeText(__('This tour needs a booking waiting for your response.'));
    }

    public function test_help_tour_view_survives_livewire_updates_without_a_database_table(): void
    {
        $user = User::factory()->create(['tours_auto_start' => true]);

        $this->actingAs($user);

        Livewire::actingAs($user)
            ->test(ViewHelp::class, ['record' => DashboardTour::KEY])
            ->assertOk()
            ->set('toursAutoStart', false)
            ->assertOk()
            ->assertSet('toursAutoStart', false);

        $this->assertFalse($user->fresh()->tours_auto_start);
    }

    public function test_global_search_finds_tours_by_label_and_keyword(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $helpLabel = HelpResource::getPluralModelLabel();

        $helpResults = collect($this->searchCategories('Your home')->get($helpLabel) ?? []);
        $this->assertContains(__('Your home'), $helpResults->map(fn ($result): string => (string) $result->title)->all());

        $helpByKeyword = collect($this->searchCategories('dashboard')->get($helpLabel) ?? []);
        $this->assertContains(__('Your home'), $helpByKeyword->map(fn ($result): string => (string) $result->title)->all());

        $url = HelpResource::getUrl('view', ['record' => DashboardTour::KEY], panel: 'member');
        $this->assertContains($url, $helpByKeyword->map(fn ($result): string => $result->url)->all());
    }

    public function test_global_search_omits_not_offered_tours(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member);

        $helpResults = collect($this->searchCategories('activities')->get(HelpResource::getPluralModelLabel()) ?? []);

        $this->assertNotContains(
            __('Team activities'),
            $helpResults->map(fn ($result): string => (string) $result->title)->all(),
        );
    }

    /**
     * @return Collection<string, Collection<int, GlobalSearchResult>|array<int, GlobalSearchResult>>
     */
    private function searchCategories(string $query): Collection
    {
        $results = Filament::getGlobalSearchProvider()->getResults($query);

        $this->assertInstanceOf(GlobalSearchResults::class, $results);

        return $results->getCategories();
    }
}
