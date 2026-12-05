<?php

namespace Tests\Feature\Teams;

use App\Filament\Teams\Resources\Venues\Pages\CreateVenue;
use App\Filament\Teams\Resources\Venues\Pages\EditVenue;
use App\Filament\Teams\Resources\Venues\Pages\ListVenues;
use App\Filament\Teams\Resources\Venues\VenueResource;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VenueResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_the_venue_list_is_sorted_by_name(): void
    {
        $manager = User::factory()->teamManager()->create();
        $zebra = Venue::factory()->create(['name' => 'Zebra']);
        $archery = Venue::factory()->create(['name' => 'Archery']);
        $climbing = Venue::factory()->create(['name' => 'Climbing']);

        $this->actingAs($manager);
        $team = $manager->managedTeams()->firstOrFail();

        Livewire::test(ListVenues::class)
            ->assertCanSeeTableRecords([$archery, $climbing, $zebra], inOrder: true)
            ->assertActionHasUrl(
                TestAction::make('edit')->table($climbing),
                VenueResource::getUrl('edit', ['record' => $climbing], panel: 'teams', tenant: $team),
            );
    }

    public function test_the_venue_list_can_search_by_name_and_address_fields(): void
    {
        $manager = User::factory()->teamManager()->create();
        $climbing = Venue::factory()->create([
            'name' => 'Climbing Wall',
            'city' => 'Leicester',
        ]);
        $other = Venue::factory()->create([
            'name' => 'Shooting Range',
            'city' => 'Kirkby Mallory',
        ]);

        $this->actingAs($manager);

        Livewire::test(ListVenues::class)
            ->searchTable('climb')
            ->assertCanSeeTableRecords([$climbing])
            ->assertCanNotSeeTableRecords([$other])
            ->searchTable('Kirkby')
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$climbing]);
    }

    public function test_a_manager_can_create_a_catalog_venue_for_their_team(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();

        $this->actingAs($manager);

        Livewire::test(CreateVenue::class)
            ->fillForm([
                'name' => 'New Team Hall',
                'street' => '10 New Road',
                'city' => 'Anytown',
            ])
            ->goToNextWizardStep()
            ->assertSeeText('No similar venues were found')
            ->goToNextWizardStep()
            ->assertSeeText('New venue to create')
            ->assertSeeText('Create venue')
            ->call('create')
            ->assertHasNoFormErrors();

        $venue = Venue::query()->where('name', 'New Team Hall')->firstOrFail();

        $this->assertTrue($team->venues()->whereKey($venue->getKey())->exists());
        $this->assertNull($venue->booking_id);
    }

    public function test_the_venue_creation_wizard_can_review_and_return_to_a_similar_venue(): void
    {
        $manager = User::factory()->teamManager()->create();
        $venue = Venue::factory()->create([
            'name' => 'Similar Hall',
            'street' => '1 Example Road',
            'notes' => 'Use the side entrance.',
        ]);

        $this->actingAs($manager);

        Livewire::test(CreateVenue::class)
            ->assertSeeText('Create venue')
            ->fillForm([
                'name' => 'Similar Hall',
                'street' => '1 Example Road',
            ])
            ->goToNextWizardStep()
            ->assertSchemaComponentExists(
                'similar_venue_id',
                checkComponentUsing: fn (Radio $radio): bool => ! $radio->isInline()
                    && isset($radio->getOptions()[$venue->getKey()]),
            )
            ->assertSeeText('Similar Hall')
            ->fillForm([
                'similar_venue_id' => $venue->getKey(),
            ])
            ->goToNextWizardStep()
            ->assertSeeText('1 Example Road')
            ->assertSeeText('Use the side entrance.')
            ->assertSeeText('Use venue')
            ->goToPreviousWizardStep()
            ->assertSeeText('Similar Hall')
            ->assertFormFieldExists('similar_venue_id')
            ->goToPreviousWizardStep()
            ->assertFormFieldExists('name');
    }

    public function test_choosing_the_new_venue_option_clears_a_selected_similar_venue_and_creates_it(): void
    {
        $manager = User::factory()->teamManager()->create();
        $venue = Venue::factory()->create([
            'name' => 'Similar Hall',
            'postcode' => 'AB1 2CD',
        ]);

        $this->actingAs($manager);

        Livewire::test(CreateVenue::class)
            ->fillForm([
                'name' => 'Similar Hall Annexe',
                'postcode' => 'AB1 2CD',
            ])
            ->goToNextWizardStep()
            ->set('data.similar_venue_id', $venue->getKey())
            ->assertFormSet(['similar_venue_id' => $venue->getKey()])
            ->set('data.use_new_venue', '1')
            ->assertFormSet(['similar_venue_id' => null])
            ->goToNextWizardStep()
            ->assertSeeText('New venue to create')
            ->assertSeeText('Create venue')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('venues', ['name' => 'Similar Hall Annexe']);
    }

    public function test_a_manager_creates_venues_through_the_wizard_without_the_give_action(): void
    {
        $manager = User::factory()->teamManager()->create();

        $this->actingAs($manager);

        $team = $manager->managedTeams()->firstOrFail();

        Livewire::test(ListVenues::class)
            ->assertActionVisible('create')
            ->assertActionHasUrl(
                'create',
                VenueResource::getUrl('create', panel: 'teams', tenant: $team),
            )
            ->assertActionHidden('give');
    }

    public function test_a_system_admin_can_give_a_venue_from_a_searchable_list(): void
    {
        // Venue factory attaches to the latest team when one exists.
        $venue = Venue::factory()->create();
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create();

        $this->actingAs($admin);
        Filament::setTenant($team);

        Livewire::test(ListVenues::class)
            ->assertActionVisible('give')
            ->mountAction('give')
            ->assertSchemaComponentExists('venue_id', checkComponentUsing: fn (Select $select): bool => $select->isSearchable());

        Livewire::test(ListVenues::class)
            ->callAction('give', data: ['venue_id' => $venue->getKey()])
            ->assertDispatched('refresh-sidebar')
            ->assertDispatched('refresh-topbar');

        $this->assertTrue($team->venues()->whereKey($venue->getKey())->exists());
    }

    public function test_removing_a_venue_refreshes_navigation_chrome(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $venue = Venue::factory()->create();
        $team->addVenue($venue);

        $this->actingAs($manager);

        Livewire::test(ListVenues::class)
            ->callTableAction('remove', $venue)
            ->assertDispatched('refresh-sidebar')
            ->assertDispatched('refresh-topbar');

        $this->assertFalse($team->fresh()->venues()->whereKey($venue->getKey())->exists());
    }

    public function test_a_manager_can_edit_a_catalog_venue_used_only_by_their_team(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $venue = Venue::factory()->create(['name' => 'Team Hall']);
        $team->addVenue($venue);

        $this->actingAs($manager);

        Livewire::test(EditVenue::class, ['record' => $venue->getKey()])
            ->fillForm(['name' => 'Updated Team Hall'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('venues', [
            'id' => $venue->getKey(),
            'name' => 'Updated Team Hall',
        ]);
    }

    public function test_shared_catalog_venue_cannot_be_edited_by_a_manager(): void
    {
        $manager = User::factory()->teamManager()->create();
        $venue = Venue::factory()->create(['name' => 'Shared Hall']);
        $otherTeam = Team::factory()->create();
        $otherTeam->addVenue($venue);

        $this->actingAs($manager);

        $this->assertFalse($manager->can('update', $venue));

        Livewire::test(ListVenues::class)
            ->assertTableActionVisible('edit', $venue)
            ->assertTableActionDisabled('edit', $venue)
            ->assertTableActionExists(
                'edit',
                fn (Action $action): bool => $action->getTooltip()
                    === 'This venue is shared by more than one team. Contact the site admin to make changes.',
                $venue,
            );
    }

    public function test_a_manager_can_remove_a_catalog_venue_without_deleting_it(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $venue = Venue::factory()->create(['name' => 'Removed Team Hall']);

        $this->actingAs($manager);

        Livewire::test(ListVenues::class)
            ->callTableAction('remove', $venue);

        $this->assertFalse($team->venues()->whereKey($venue->getKey())->exists());
        $this->assertModelExists($venue);
    }
}
