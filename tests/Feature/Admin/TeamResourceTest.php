<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\Teams\Pages\CreateTeam;
use App\Filament\Admin\Resources\Teams\Pages\EditTeam;
use App\Filament\Admin\Resources\Teams\Pages\ListTeams;
use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Support\Tables\PersonFilter;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class TeamResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
    }

    public function test_the_team_list_is_sorted_by_name(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $zebra = Team::factory()->create(['name' => 'Zebra']);
        $archery = Team::factory()->create(['name' => 'Archery']);
        $climbing = Team::factory()->create(['name' => 'Climbing']);

        $this->actingAs($admin);

        Livewire::test(ListTeams::class)
            ->assertCanSeeTableRecords([$archery, $climbing, $zebra], inOrder: true)
            ->sortTable('name', 'desc')
            ->assertCanSeeTableRecords([$zebra, $climbing, $archery], inOrder: true);
    }

    public function test_the_managers_column_shows_a_placeholder_when_empty(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        Team::factory()->create(['name' => 'Unstaffed']);

        $this->actingAs($admin);

        Livewire::test(ListTeams::class)
            ->assertSee('No managers')
            ->assertSeeHtml('fi-ta-placeholder');
    }

    public function test_the_first_manager_select_shows_person_avatars(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $manager = User::factory()->create(['name' => 'Casey Manager']);
        $avatarUrl = Avatars::userUrl($manager, 64);

        $this->actingAs($admin);

        Livewire::test(CreateTeam::class)
            ->assertSchemaComponentExists('manager_id', checkComponentUsing: function (Select $select) use ($manager, $avatarUrl): bool {
                $label = $select->getOptionLabelFromRecord($manager);

                return str_contains($label, 'Casey Manager')
                    && str_contains($label, e($avatarUrl));
            });
    }

    public function test_the_managers_column_links_a_single_manager(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create(['name' => 'Climbing']);
        $manager = User::factory()->teamManager($team)->create(['name' => 'Casey Manager']);

        $this->actingAs($admin);

        $managerUrl = MemberResource::personUrlFor($manager, $team);
        $avatarUrl = (string) $manager->getFilamentAvatarUrl();

        Livewire::test(ListTeams::class)
            ->assertSee('Casey Manager')
            ->assertSee('fi-ta-person', false)
            ->assertSeeHtml($managerUrl)
            ->assertSee(str_replace('&', '&amp;', $avatarUrl), false);
    }

    public function test_the_managers_column_stacks_multiple_managers_and_opens_a_list_modal(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create(['name' => 'Climbing']);
        $first = User::factory()->teamManager($team)->create(['name' => 'Alex Manager']);
        User::factory()->teamManager($team)->create(['name' => 'Blake Manager']);
        User::factory()->teamManager($team)->create(['name' => 'Casey Manager']);
        $fourth = User::factory()->teamManager($team)->create(['name' => 'Drew Manager']);

        $this->actingAs($admin);

        $firstUrl = MemberResource::personUrlFor($first, $team);
        $fourthUrl = MemberResource::personUrlFor($fourth, $team);

        Livewire::test(ListTeams::class)
            ->assertSeeHtml('fi-stacked')
            ->assertSeeHtml('+1')
            ->mountAction(TestAction::make('personStack_managers_name')->table($team))
            ->assertMountedActionModalSee('Alex Manager')
            ->assertMountedActionModalSee('Blake Manager')
            ->assertMountedActionModalSee('Casey Manager')
            ->assertMountedActionModalSee('Drew Manager')
            ->assertMountedActionModalSeeHtml($firstUrl)
            ->assertMountedActionModalSeeHtml($fourthUrl);
    }

    public function test_the_manager_filter_lists_only_active_managers(): void
    {
        $admin = User::factory()->systemAdmin()->create(['name' => 'Site Admin']);
        $team = Team::factory()->create();
        $active = User::factory()->teamManager($team)->create(['name' => 'Active Manager']);
        $suspended = User::factory()->teamManager($team)->create([
            'name' => 'Suspended Manager',
            'suspended' => true,
        ]);
        $member = User::factory()->teamMember($team)->create(['name' => 'Team Member']);
        $former = User::factory()->teamManager($team)->create(['name' => 'Former Manager']);
        $team->recordLeft($former);

        $this->actingAs($admin);

        /** @var PersonFilter $filter */
        $filter = Livewire::test(ListTeams::class)
            ->instance()
            ->getTable()
            ->getFilter('managers.id');

        $names = $filter
            ->getRelationshipQuery()
            ->pluck('name');

        $this->assertTrue($names->contains($active->name));
        $this->assertFalse($names->contains($suspended->name));
        $this->assertFalse($names->contains($member->name));
        $this->assertFalse($names->contains($former->name));
        $this->assertFalse($names->contains($admin->name));

        $field = $filter->getFormField();
        $this->assertInstanceOf(PersonSelect::class, $field);

        $avatarUrl = Avatars::userUrl($active, 64);
        $label = $field->getOptionLabelFromRecord($active);

        $this->assertStringContainsString('Active Manager', $label);
        $this->assertStringContainsString(e($avatarUrl), $label);
    }

    public function test_the_manager_filter_none_option_includes_teams_with_only_a_suspended_manager(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $open = Team::factory()->create(['name' => 'Open']);
        $suspendedOnly = Team::factory()->create(['name' => 'Suspended Only']);
        $covered = Team::factory()->create(['name' => 'Covered']);
        User::factory()->teamManager($suspendedOnly)->create(['suspended' => true]);
        User::factory()->teamManager($covered)->create();

        $this->actingAs($admin);

        Livewire::test(ListTeams::class)
            ->filterTable('managers.id', '__empty')
            ->assertCanSeeTableRecords([$open, $suspendedOnly])
            ->assertCanNotSeeTableRecords([$covered]);
    }

    public function test_a_one_word_from_name_cannot_be_saved(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $manager = User::factory()->create();

        $this->actingAs($admin);

        Livewire::test(CreateTeam::class)
            ->fillForm([
                'name' => 'Testing',
                'manager_id' => $manager->id,
            ])
            ->assertSee('Mail is sent as Testing <team+testing@')
            ->call('create')
            ->assertHasFormErrors(['mail_from_name']);

        $this->assertDatabaseMissing(Team::class, ['name' => 'Testing']);

        Livewire::test(CreateTeam::class)
            ->fillForm([
                'name' => 'Testing',
                'mail_from_name' => 'Fox Coverts Testing',
                'manager_id' => $manager->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $team = Team::query()->where('name', 'Testing')->first();

        $this->assertInstanceOf(Team::class, $team);
        $this->assertSame('Fox Coverts Testing', $team->mail_from_name);
        $this->assertFalse($team->mailFromNameIsThin());
    }

    public function test_editing_a_one_word_team_requires_a_two_word_from_name(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create([
            'name' => 'Testing',
            'slug' => 'testing',
            'mail_from_name' => null,
        ]);

        $this->actingAs($admin);

        Livewire::test(EditTeam::class, ['record' => $team->slug])
            ->assertSee('Mail is sent as Testing <team+testing@')
            ->call('save')
            ->assertHasFormErrors(['mail_from_name']);

        $this->assertNull($team->fresh()->mail_from_name);

        Livewire::test(EditTeam::class, ['record' => $team->slug])
            ->fillForm([
                'mail_from_name' => 'Fox Coverts Testing',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Fox Coverts Testing', $team->fresh()->mail_from_name);
    }

    public function test_editing_a_team_shows_and_saves_its_booking_defaults(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create([
            'default_booking_start' => 'next Saturday 10:00',
            'default_booking_duration' => 150,
        ]);

        $this->actingAs($admin);

        Livewire::test(EditTeam::class, ['record' => $team->slug])
            ->assertFormSet([
                'default_booking_start' => 'next Saturday 10:00',
                'duration_hours' => 2,
                'duration_minutes' => 30,
            ])
            ->fillForm([
                'default_booking_start' => 'next Sunday 09:30',
                'duration_hours' => 1,
                'duration_minutes' => 30,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $team->refresh();

        $this->assertSame('next Sunday 09:30', $team->default_booking_start);
        $this->assertSame(90, $team->default_booking_duration);
    }

    public function test_a_default_start_that_can_land_in_the_past_cannot_be_saved(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create([
            'default_booking_start' => 'next Saturday 10:00',
            'default_booking_duration' => 120,
        ]);

        $this->actingAs($admin);

        Livewire::test(EditTeam::class, ['record' => $team->slug])
            ->fillForm(['default_booking_start' => 'yesterday 10:00'])
            ->call('save')
            ->assertHasFormErrors(['default_booking_start']);

        $this->assertSame('next Saturday 10:00', $team->fresh()->default_booking_start);
    }

    public function test_a_default_duration_outside_the_limits_cannot_be_saved(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create(['default_booking_duration' => 120]);

        $this->actingAs($admin);

        Livewire::test(EditTeam::class, ['record' => $team->slug])
            ->fillForm(['duration_hours' => 0, 'duration_minutes' => 5])
            ->call('save')
            ->assertHasFormErrors(['duration_minutes']);

        $this->assertSame(120, $team->fresh()->default_booking_duration);
    }
}
