<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Tables;

use App\Enums\BookingAttendeeStatus;
use App\Enums\MembershipRole;
use App\Enums\TaskAttendeeStatus;
use App\Filament\Admin\Resources\Activities\Pages\ViewActivity;
use App\Filament\Admin\Resources\Activities\RelationManagers\TeamsRelationManager as ActivityTeamsRelationManager;
use App\Filament\Admin\Resources\Teams\Pages\ListTeams;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Admin\Resources\Users\RelationManagers\MembershipsRelationManager;
use App\Filament\Admin\Resources\Venues\Pages\ViewVenue;
use App\Filament\Admin\Resources\Venues\RelationManagers\TeamsRelationManager as VenueTeamsRelationManager;
use App\Filament\Member\Resources\Bookings\Pages\ListBookings;
use App\Filament\Member\Resources\NewsPosts\Pages\ListNewsPosts as MemberListNewsPosts;
use App\Filament\Member\Resources\Tasks\Pages\ListTasks;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class TeamColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_teams_list_shows_a_rounded_team_mark_and_name(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create(['name' => 'Climbing']);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $html = Livewire::test(ListTeams::class)
            ->assertCanSeeTableRecords([$team])
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_the_memberships_relation_shows_a_rounded_team_mark_and_name(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing']);
        $admin = User::factory()->systemAdmin()->teamManager($team)->create();
        $membership = $admin->memberships()->where('team_id', $team->id)->firstOrFail();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $html = Livewire::test(MembershipsRelationManager::class, [
            'ownerRecord' => $admin,
            'pageClass' => ViewUser::class,
        ])
            ->assertCanSeeTableRecords([$membership])
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_venue_and_activity_team_lists_show_a_rounded_team_mark_and_name(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $team = Team::factory()->create(['name' => 'Climbing']);
        $venue = Venue::factory()->create();
        $audience = Audience::factory()->create();
        $activity = Activity::factory()->withAudience($audience)->create();
        $team->addVenue($venue);
        $team->addActivity($activity);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $venueHtml = Livewire::test(VenueTeamsRelationManager::class, [
            'ownerRecord' => $venue,
            'pageClass' => ViewVenue::class,
        ])
            ->assertCanSeeTableRecords([$team])
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $activityHtml = Livewire::test(ActivityTeamsRelationManager::class, [
            'ownerRecord' => $activity,
            'pageClass' => ViewActivity::class,
        ])
            ->assertCanSeeTableRecords([$team])
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($venueHtml, $team);
        $this->assertTeamAvatarIsRounded($activityHtml, $team);
    }

    public function test_the_member_tasks_list_shows_a_rounded_team_mark_instead_of_a_brand_badge(): void
    {
        $team = Team::factory()->withTasks()->create(['name' => 'Climbing']);
        $second = Team::factory()->withTasks()->create(['name' => 'Kayaking']);
        $member = User::factory()->teamMember($team)->create();
        $second->grant($member, MembershipRole::Member);
        $task = Task::factory()->forTeam($team)->create(['summary' => 'Check ropes']);
        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $html = Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$task])
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->assertDontSeeHtml('fi-ta-team-heading')
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
        $this->assertTeamTooltipIsOnTheMark($html, $team);
    }

    public function test_the_member_bookings_list_shows_a_rounded_team_mark_instead_of_a_brand_badge(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing']);
        $member = User::factory()->teamMember($team)->create();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $booking->attendees()->attach($member->id, ['status' => BookingAttendeeStatus::Accepted->value]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $html = Livewire::test(ListBookings::class)
            ->assertCanSeeTableRecords([$booking])
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->assertDontSeeHtml('fi-ta-team-heading')
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
        $this->assertTeamTooltipIsOnTheMark($html, $team);
    }

    public function test_the_member_news_list_shows_a_rounded_team_mark_instead_of_a_brand_badge(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing']);
        $member = User::factory()->teamMember($team)->create();
        NewsPost::factory()->forTeam($team)->published()->create(['title' => 'Wall night']);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $html = Livewire::test(MemberListNewsPosts::class)
            ->assertSee('Wall night')
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_the_admin_users_list_shows_one_team_as_a_mark_and_name(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing']);
        $admin = User::factory()->systemAdmin()->create();
        $member = User::factory()->teamMember($team)->create();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $html = Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$member])
            ->assertSee('Climbing')
            ->assertSee(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $team);
    }

    public function test_the_admin_users_list_stacks_several_team_marks_and_lists_them_in_a_modal(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $climbing = Team::factory()->create(['name' => 'Climbing']);
        $archery = Team::factory()->create(['name' => 'Archery']);
        $kayaking = Team::factory()->create(['name' => 'Kayaking']);
        $caving = Team::factory()->create(['name' => 'Caving']);
        $member = User::factory()
            ->teamMember($climbing)
            ->teamMember($archery)
            ->teamMember($kayaking)
            ->teamMember($caving)
            ->create();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        $html = Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$member])
            ->assertSeeHtml('fi-ta-team-stack-faces')
            ->assertSeeHtml('+1')
            ->assertSee(str_replace('&', '&amp;', (string) $climbing->getFilamentAvatarUrl()), false)
            ->html();

        $this->assertTeamAvatarIsRounded($html, $climbing);
        $this->assertStringContainsString('fi-ta-team-stack-faces', $html);
        $this->assertDoesNotMatchRegularExpression('/fi-ta-team-stack-faces[^"]*fi-circular/', $html);

        Livewire::test(ListUsers::class)
            ->mountAction(TestAction::make('teamStack_teams_name')->table($member))
            ->assertMountedActionModalSee('Climbing')
            ->assertMountedActionModalSee('Archery')
            ->assertMountedActionModalSee('Kayaking')
            ->assertMountedActionModalSee('Caving');
    }

    private function assertTeamAvatarIsRounded(string $html, Team $team): void
    {
        $src = preg_quote(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), '/');

        $this->assertMatchesRegularExpression(
            '/<img(?=[^>]*src="'.$src.'")(?=[^>]*class="[^"]*rounded-md)[^>]*>/',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<img(?=[^>]*src="'.$src.'")(?=[^>]*fi-circular)[^>]*>/',
            $html,
        );
    }

    private function assertTeamTooltipIsOnTheMark(string $html, Team $team): void
    {
        $src = preg_quote(str_replace('&', '&amp;', (string) $team->getFilamentAvatarUrl()), '/');
        $name = preg_quote($team->name, '/');

        $this->assertMatchesRegularExpression(
            '/<img(?=[^>]*src="'.$src.'")(?=[^>]*x-tooltip="[^"]*'.$name.')[^>]*>/',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<div(?=[^>]*class="[^"]*fi-ta-team)(?=[^>]*x-tooltip=)[^>]*>/',
            $html,
        );
    }
}
