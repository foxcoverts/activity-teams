<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\EquipmentSets\EquipmentSetResource;
use App\Filament\Teams\Resources\EquipmentSets\Pages\ManageEquipmentSets;
use App\Models\Activity;
use App\Models\EquipmentSet;
use App\Models\EquipmentSetGroup;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class EquipmentSetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_manager_can_create_equipment_set_when_debrief_enabled(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->first();
        $this->assertInstanceOf(Team::class, $team);
        $team->enableFeature(TeamFeature::Debrief, now()->subDay());
        $team->save();

        $activity = Activity::factory()->create();
        $team->addActivity($activity);

        $this->actingAs($manager);
        Filament::setTenant($team);

        $defaultGroup = EquipmentSetGroup::ensureDefaultFor($team);

        Livewire::test(ManageEquipmentSets::class)
            ->callAction('addSet', data: [
                'name' => 'Belay kit',
                'equipment_set_group_id' => $defaultGroup->id,
                'activities' => [$activity->id],
            ], arguments: [
                'group' => $defaultGroup->id,
            ])
            ->assertHasNoActionErrors();

        $set = EquipmentSet::query()->where('team_id', $team->id)->where('name', 'Belay kit')->first();
        $this->assertInstanceOf(EquipmentSet::class, $set);
        $this->assertTrue($set->activities->contains($activity));
        $this->assertSame((string) $defaultGroup->id, (string) $set->equipment_set_group_id);
    }

    public function test_equipment_sets_nav_hidden_without_debrief_feature(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->first();
        $this->assertInstanceOf(Team::class, $team);

        $this->actingAs($manager);
        Filament::setTenant($team);

        $this->assertFalse(EquipmentSetResource::canViewAny());
        $this->assertFalse(EquipmentSetResource::canAccess());
    }

    public function test_system_admin_can_manage_sets_without_being_manager(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->first();
        $this->assertInstanceOf(Team::class, $team);
        $team->enableFeature(TeamFeature::Debrief, now()->subDay());
        $team->save();

        $this->assertFalse($admin->manages($team));

        $this->actingAs($admin);
        Filament::setTenant($team);

        $this->assertTrue(EquipmentSetResource::canViewAny());

        Livewire::test(ManageEquipmentSets::class)
            ->assertSuccessful();
    }

    public function test_manager_can_move_set_between_groups(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->teams()->first();
        $this->assertInstanceOf(Team::class, $team);
        $team->enableFeature(TeamFeature::Debrief, now()->subDay());
        $team->save();

        $default = EquipmentSetGroup::ensureDefaultFor($team);
        $ropes = EquipmentSetGroup::factory()->forTeam($team)->create([
            'label' => 'Ropes',
            'rank' => 2,
        ]);
        $set = EquipmentSet::factory()->forTeam($team)->create([
            'name' => 'Dynamic',
            'equipment_set_group_id' => $default->id,
        ]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(ManageEquipmentSets::class)
            ->call('moveSetToGroup', $set->id, $ropes->id)
            ->assertSuccessful();

        $this->assertSame((string) $ropes->id, (string) $set->fresh()->equipment_set_group_id);

        Livewire::test(ManageEquipmentSets::class)
            ->callAction('moveSet', data: [
                'equipment_set_group_id' => $default->id,
            ], arguments: [
                'set' => $set->id,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame((string) $default->id, (string) $set->fresh()->equipment_set_group_id);
    }
}
