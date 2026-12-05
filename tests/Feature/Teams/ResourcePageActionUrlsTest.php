<?php

namespace Tests\Feature\Teams;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\Documents\DocumentResource;
use App\Filament\Teams\Resources\Documents\Pages\ListDocuments;
use App\Filament\Teams\Resources\Documents\Pages\ViewDocument;
use App\Filament\Teams\Resources\IssuedMerchandises\IssuedMerchandiseResource;
use App\Filament\Teams\Resources\IssuedMerchandises\Pages\ListIssuedMerchandises;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Filament\Teams\Resources\Members\Pages\ListMembers;
use App\Filament\Teams\Resources\Members\Pages\ViewMember;
use App\Filament\Teams\Resources\MerchandiseItems\MerchandiseItemResource;
use App\Filament\Teams\Resources\MerchandiseItems\Pages\ListMerchandiseItems;
use App\Filament\Teams\Resources\NewsPosts\NewsPostResource;
use App\Filament\Teams\Resources\NewsPosts\Pages\ListNewsPosts;
use App\Filament\Teams\Resources\NewsPosts\Pages\ViewNewsPost;
use App\Filament\Teams\Resources\Tasks\Pages\ListTasks;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Filament\Teams\Resources\Venues\Pages\ListVenues;
use App\Filament\Teams\Resources\Venues\VenueResource;
use App\Models\Document;
use App\Models\IssuedMerchandise;
use App\Models\MerchandiseItem;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ResourcePageActionUrlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_list_create_actions_link_to_create_pages(): void
    {
        $team = $this->teamWithTasksAndShop();
        $manager = User::factory()->teamManager($team)->create();

        $this->actingAs($manager);

        Livewire::test(ListTasks::class)
            ->assertActionHasUrl(
                'create',
                TaskResource::getUrl('create', panel: 'teams', tenant: $team),
            );

        Livewire::test(ListVenues::class)
            ->assertActionHasUrl(
                'create',
                VenueResource::getUrl('create', panel: 'teams', tenant: $team),
            );

        Livewire::test(ListDocuments::class)
            ->assertActionHasUrl(
                'create',
                DocumentResource::getUrl('create', panel: 'teams', tenant: $team),
            );

        Livewire::test(ListNewsPosts::class)
            ->assertActionHasUrl(
                'create',
                NewsPostResource::getUrl('create', panel: 'teams', tenant: $team),
            );

        Livewire::test(ListMerchandiseItems::class)
            ->assertActionHasUrl(
                'create',
                MerchandiseItemResource::getUrl('create', panel: 'teams', tenant: $team),
            );

        Livewire::test(ListIssuedMerchandises::class)
            ->assertActionHasUrl(
                'create',
                IssuedMerchandiseResource::getUrl('create', panel: 'teams', tenant: $team),
            );
    }

    public function test_edit_actions_link_to_edit_pages(): void
    {
        $team = $this->teamWithTasksAndShop();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        $venue = Venue::factory()->create();
        $team->addVenue($venue);
        $document = Document::factory()->forTeam($team)->create();
        $news = NewsPost::factory()->forTeam($team)->create();
        $item = MerchandiseItem::factory()->for($team)->create();
        $issued = IssuedMerchandise::factory()->forTeam($team)->forItem($item)->create([
            'user_id' => $member->getKey(),
        ]);

        $this->actingAs($manager);

        Livewire::test(ListTasks::class)
            ->assertActionHasUrl(
                TestAction::make('edit')->table($task),
                TaskResource::getUrl('edit', ['record' => $task], panel: 'teams', tenant: $team),
            );

        Livewire::test(ListMembers::class)
            ->assertActionHasUrl(
                TestAction::make('edit')->table($member),
                MemberResource::getUrl('edit', ['record' => $member], panel: 'teams', tenant: $team),
            );

        Livewire::test(ViewMember::class, ['record' => $member->getRouteKey()])
            ->assertActionHasUrl(
                'edit',
                MemberResource::getUrl('edit', ['record' => $member], panel: 'teams', tenant: $team),
            );

        Livewire::test(ListVenues::class)
            ->assertActionHasUrl(
                TestAction::make('edit')->table($venue),
                VenueResource::getUrl('edit', ['record' => $venue], panel: 'teams', tenant: $team),
            );

        Livewire::test(ViewDocument::class, ['record' => $document->getRouteKey()])
            ->assertActionHasUrl(
                'edit',
                DocumentResource::getUrl('edit', ['record' => $document], panel: 'teams', tenant: $team),
            );

        Livewire::test(ViewNewsPost::class, ['record' => $news->getRouteKey()])
            ->assertActionHasUrl(
                'edit',
                NewsPostResource::getUrl('edit', ['record' => $news], panel: 'teams', tenant: $team),
            );

        Livewire::test(ListMerchandiseItems::class)
            ->assertActionHasUrl(
                TestAction::make('edit')->table($item),
                MerchandiseItemResource::getUrl('edit', ['record' => $item], panel: 'teams', tenant: $team),
            );

        Livewire::test(ListIssuedMerchandises::class)
            ->assertActionHasUrl(
                TestAction::make('edit')->table($issued),
                IssuedMerchandiseResource::getUrl('edit', ['record' => $issued], panel: 'teams', tenant: $team),
            );
    }

    private function teamWithTasksAndShop(): Team
    {
        return Team::factory()->create([
            'features' => [
                TeamFeature::Tasks->value => true,
                TeamFeature::Shop->value => true,
            ],
        ]);
    }
}
