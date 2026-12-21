<?php

declare(strict_types=1);

namespace Tests\Feature\Teams;

use App\Enums\AccountStatus;
use App\Enums\AgeGroup;
use App\Enums\MembershipRole;
use App\Filament\Teams\Resources\Members\Pages\ListMembers;
use App\Filament\Teams\Resources\Members\Pages\ViewMember;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class MemberDirectoryDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_the_members_list_shows_account_status_and_team_roles(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $member = User::factory()->teamMember($team)->create();
        $suspended = User::factory()->teamMember($team)->create(['suspended' => true]);
        $deleted = User::factory()->teamMember($team)->deleted()->create();
        $deleted = User::withTrashed()->findOrFail($deleted->id);

        $invited = User::factory()->placeholder()->create();
        $team->grant($invited, MembershipRole::Member);
        TeamInvitation::factory()->create([
            'team_id' => $team->id,
            'user_id' => $invited->id,
        ]);

        $this->actingAs($manager);

        Livewire::test(ListMembers::class)
            ->assertCanSeeTableRecords([$manager, $member, $suspended, $deleted, $invited])
            ->assertTableColumnStateSet('status', AccountStatus::Active, $member)
            ->assertTableColumnStateSet('status', AccountStatus::Suspended, $suspended)
            ->assertTableColumnStateSet('status', AccountStatus::Deleted, $deleted)
            ->assertTableColumnStateSet('status', AccountStatus::Invited, $invited)
            ->assertTableColumnStateSet('membership_role', MembershipRole::Manager, $manager)
            ->assertTableColumnStateSet('membership_role', MembershipRole::Member, $member);
    }

    public function test_role_and_status_filters_combine_using_only_the_current_team_role(): void
    {
        $team = Team::factory()->create();
        $other = Team::factory()->create();
        $manager = User::factory()->teamManager($team)->create();
        $member = User::factory()->teamMember($team)->teamManager($other)->create();
        $invited = User::factory()->placeholder()->teamMember($team)->create();
        TeamInvitation::factory()->for($team)->for($invited)->create();
        $parent = User::factory()->teamMember($other)->create();
        $team->grant($parent, MembershipRole::Parent);
        $this->actingAs($manager);

        Livewire::test(ListMembers::class)
            ->filterTable('role', MembershipRole::Manager)
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$manager])
            ->filterTable('role', MembershipRole::Member)
            ->assertCountTableRecords(2)
            ->assertCanSeeTableRecords([$member, $invited])
            ->filterTable('status', AccountStatus::Invited)
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$invited])
            ->filterTable('role', MembershipRole::Parent)
            ->assertCountTableRecords(0)
            ->removeTableFilter('status')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$parent]);
    }

    public function test_the_member_view_shows_active_status_and_the_current_team_role(): void
    {
        $manager = User::factory()->teamManager()->create();

        $this->actingAs($manager);

        Livewire::test(ViewMember::class, ['record' => $manager->id])
            ->assertSchemaStateSet([
                'status_badges' => [AccountStatus::Active],
                'membership_role' => MembershipRole::Manager,
            ]);
    }

    public function test_the_member_view_shows_suspended_instead_of_active(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $suspended = User::factory()->teamMember($team)->create(['suspended' => true]);

        $this->actingAs($manager);

        Livewire::test(ViewMember::class, ['record' => $suspended->id])
            ->assertSchemaStateSet([
                'status_badges' => [AccountStatus::Suspended],
                'membership_role' => MembershipRole::Member,
            ]);
    }

    public function test_the_member_view_shows_under18_status_for_under18_members(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $under18 = User::factory()->teamMember($team)->underEighteen()->create();

        $this->actingAs($manager);

        Livewire::test(ViewMember::class, ['record' => $under18->id])
            ->assertSuccessful()
            ->assertSchemaStateSet([
                'status_badges' => [AccountStatus::Active, AgeGroup::Under18],
                'membership_role' => MembershipRole::Member,
            ]);
    }
}
