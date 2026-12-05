<?php

namespace Tests\Feature;

use App\Filament\Help\HelpResource;
use App\Filament\Help\Pages\ListHelp;
use App\Filament\Help\Pages\ViewHelp;
use App\Filament\Member\Pages\Dashboard;
use App\Models\User;
use App\Tours\Member\AvatarTour;
use App\Tours\Member\BookingViewTour;
use App\Tours\Member\CalendarFeedsTour;
use App\Tours\Member\CompleteDebriefTour;
use App\Tours\Member\DashboardTour;
use App\Tours\Member\InboxTour;
use App\Tours\Member\LeadInstructorTour;
use App\Tours\Member\MaybeBookingTour;
use App\Tours\Member\PassKeyTour;
use App\Tours\Member\RespondToBookingTour;
use App\Tours\Member\RespondToTaskTour;
use App\Tours\Teams\ActivitiesTour;
use App\Tours\Teams\CreateBookingTour;
use App\Tours\Teams\EquipmentSetsTour;
use App\Tours\Teams\InviteBookingPeopleTour;
use App\Tours\Teams\InviteTeamMembersTour;
use App\Tours\Teams\ManageBookingAttendanceTour;
use App\Tours\Teams\OrganiseEquipmentSetsTour;
use App\Tours\Teams\VenuesTour;
use App\Tours\TourRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HelpResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
        app(TourRegistry::class)->setTours([
            ActivitiesTour::class,
            AvatarTour::class,
            BookingViewTour::class,
            CalendarFeedsTour::class,
            CompleteDebriefTour::class,
            CreateBookingTour::class,
            DashboardTour::class,
            EquipmentSetsTour::class,
            InboxTour::class,
            InviteBookingPeopleTour::class,
            InviteTeamMembersTour::class,
            LeadInstructorTour::class,
            ManageBookingAttendanceTour::class,
            MaybeBookingTour::class,
            OrganiseEquipmentSetsTour::class,
            PassKeyTour::class,
            RespondToBookingTour::class,
            RespondToTaskTour::class,
            VenuesTour::class,
        ]);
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

        $byLabel = Filament::getGlobalSearchProvider()->getResults('Your home');
        $this->assertNotNull($byLabel);
        $helpResults = collect($byLabel->getCategories()->get($helpLabel) ?? []);
        $this->assertContains(__('Your home'), $helpResults->map(fn ($result): string => (string) $result->title)->all());

        $byKeyword = Filament::getGlobalSearchProvider()->getResults('dashboard');
        $this->assertNotNull($byKeyword);
        $helpByKeyword = collect($byKeyword->getCategories()->get($helpLabel) ?? []);
        $this->assertContains(__('Your home'), $helpByKeyword->map(fn ($result): string => (string) $result->title)->all());

        $url = HelpResource::getUrl('view', ['record' => DashboardTour::KEY], panel: 'member');
        $this->assertContains($url, $helpByKeyword->map(fn ($result): string => $result->url)->all());
    }

    public function test_global_search_omits_not_offered_tours(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member);

        $results = Filament::getGlobalSearchProvider()->getResults('activities');
        $this->assertNotNull($results);
        $helpResults = collect($results->getCategories()->get(HelpResource::getPluralModelLabel()) ?? []);

        $this->assertNotContains(
            __('Team activities'),
            $helpResults->map(fn ($result): string => (string) $result->title)->all(),
        );
    }
}
