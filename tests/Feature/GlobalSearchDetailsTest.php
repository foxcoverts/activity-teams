<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskStatus;
use App\Enums\TeamFeature;
use App\Filament\Admin\Resources\Keys\KeyResource as AdminKeyResource;
use App\Filament\Member\Resources\Keys\KeyResource as MemberKeyResource;
use App\Filament\Member\Resources\NewsPosts\NewsPostResource as MemberNewsPostResource;
use App\Filament\Member\Resources\Qualifications\QualificationResource as MemberQualificationResource;
use App\Filament\Member\Resources\Tasks\TaskResource as MemberTaskResource;
use App\Filament\Teams\Resources\Keys\KeyResource as TeamsKeyResource;
use App\Filament\Teams\Resources\Tasks\TaskResource as TeamsTaskResource;
use App\Models\Activity;
use App\Models\Key;
use App\Models\Lock;
use App\Models\NewsPost;
use App\Models\Qualification;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GlobalSearchDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_teams_task_search_shows_due_time_and_venue_without_team(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $this->enableTasks($team);
        $venue = Venue::factory()->create(['name' => 'Fox Coverts Campsite']);
        Task::factory()->forTeam($team)->create([
            'summary' => 'Relay slabs',
            'venue_id' => $venue->id,
            'due_at' => '2026-10-24 10:00:00',
        ]);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = $this->searchResults(TeamsTaskResource::class, 'Relay');

        $this->assertCount(1, $results);
        $this->assertSame('Relay slabs', $results[0]->title);
        $this->assertCount(3, $results[0]->details);
        $this->assertStringContainsString('Not started', $this->searchDetails($results[0])[0]);
        $this->assertStringContainsString('24 Oct 2026, 11:00', $this->searchDetails($results[0])[1]);
        $this->assertStringContainsString('Fox Coverts Campsite', $this->searchDetails($results[0])[2]);
        $this->assertStringNotContainsString($team->name, $this->searchDetails($results[0])[0]);
        $this->assertStringNotContainsString($team->name, $this->searchDetails($results[0])[1]);
        $this->assertStringNotContainsString($team->name, $this->searchDetails($results[0])[2]);
    }

    public function test_task_search_omits_empty_due_date(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $this->enableTasks($team);
        Task::factory()->forTeam($team)->completed()->create([
            'summary' => 'No due date task',
            'due_at' => null,
            'venue_id' => null,
        ]);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = $this->searchResults(TeamsTaskResource::class, 'No due');

        $this->assertCount(1, $results);
        $this->assertCount(1, $results[0]->details);
        $this->assertStringContainsString('Completed', $this->searchDetails($results[0])[0]);
    }

    public function test_member_task_search_includes_team_name(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $this->enableTasks($team);
        $team->forceFill(['name' => 'Climbing'])->save();
        $task = Task::factory()->forTeam($team)->create([
            'summary' => 'Member panel task',
            'due_at' => '2026-10-24 10:00:00',
            'venue_id' => null,
        ]);
        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        $results = $this->searchResults(MemberTaskResource::class, 'Member panel');

        $this->assertCount(1, $results);
        $this->assertCount(3, $results[0]->details);
        $this->assertStringContainsString('Not started', $this->searchDetails($results[0])[0]);
        $this->assertStringContainsString('24 Oct 2026, 11:00', $this->searchDetails($results[0])[1]);
        $this->assertStringContainsString('Climbing', $this->searchDetails($results[0])[2]);
        $this->assertSame(MemberTaskResource::viewUrl($task), $results[0]->url);
        $this->assertStringNotContainsString('tableAction=', $results[0]->url);
    }

    public function test_member_news_search_includes_team_name(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $team->forceFill(['name' => 'Climbing'])->save();
        $post = NewsPost::factory()->forTeam($team)->published()->create(['title' => 'Searchable news']);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        $results = $this->searchResults(MemberNewsPostResource::class, 'Searchable news');

        $this->assertCount(1, $results);
        $this->assertCount(1, $results[0]->details);
        $this->assertStringContainsString('Climbing', $this->searchDetails($results[0])[0]);
        $this->assertSame($post->memberUrl(), $results[0]->url);
        $this->assertStringNotContainsString('tableAction=', $results[0]->url);
    }

    public function test_teams_key_search_shows_cupboard_holder_or_me(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $other = User::factory()->teamMember($team)->create(['name' => 'Other Holder']);
        $activity = Activity::factory()->create();
        $venue = Venue::factory()->create();
        $team->activities()->sync([$activity->id]);
        $team->venues()->sync([$venue->id]);
        $lock = Lock::factory()->requiredFor($activity, $venue)->create();

        Key::factory()->unlocks($lock)->create(['name' => 'Cupboard key', 'holder_id' => null]);
        Key::factory()->heldBy($other)->unlocks($lock)->create(['name' => 'Other key']);
        Key::factory()->heldBy($manager)->unlocks($lock)->create(['name' => 'Mine key']);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $cupboard = $this->searchResults(TeamsKeyResource::class, 'Cupboard key');
        $this->assertCount(1, $cupboard);
        $this->assertStringContainsString('In the cupboard', $this->searchDetails($cupboard[0])[0]);

        $held = $this->searchResults(TeamsKeyResource::class, 'Other key');
        $this->assertCount(1, $held);
        $this->assertStringContainsString('Other Holder', $this->searchDetails($held[0])[0]);

        $mine = $this->searchResults(TeamsKeyResource::class, 'Mine key');
        $this->assertCount(1, $mine);
        $this->assertStringContainsString('Me', $this->searchDetails($mine[0])[0]);
        $this->assertStringNotContainsString($manager->name, $this->searchDetails($mine[0])[0]);
    }

    public function test_admin_key_search_shows_holder_as_me_when_admin_holds_it(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        Key::factory()->heldBy($admin)->create(['name' => 'Admin held key']);

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $results = $this->searchResults(AdminKeyResource::class, 'Admin held');

        $this->assertCount(1, $results);
        $this->assertStringContainsString('Me', $this->searchDetails($results[0])[0]);
    }

    public function test_my_keys_search_skips_the_holder_row(): void
    {
        $member = User::factory()->teamMember()->create();
        Key::factory()->heldBy($member)->create(['name' => 'Personal key']);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        $results = $this->searchResults(MemberKeyResource::class, 'Personal key');

        $this->assertCount(1, $results);
        $this->assertSame([], $results[0]->details);
    }

    public function test_qualification_search_shows_expiry_when_set(): void
    {
        $member = User::factory()->teamMember()->create();
        Qualification::factory()->for($member)->scoutPermit()->create([
            'expires_on' => '2027-06-15',
        ]);
        Qualification::factory()->for($member)->mountainTraining()->create();

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        $withExpiry = $this->searchResults(MemberQualificationResource::class, 'Climbing and Abseiling');
        $this->assertCount(1, $withExpiry);
        $this->assertStringContainsString('15 Jun 2027', $this->searchDetails($withExpiry[0])[0]);

        $withoutExpiry = $this->searchResults(MemberQualificationResource::class, 'mountain_training');
        $this->assertCount(1, $withoutExpiry);
        $this->assertSame([], $withoutExpiry[0]->details);
    }

    public function test_task_search_lists_open_tasks_before_closed_and_soonest_due_first(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $this->enableTasks($team);

        $this->travelTo('2026-12-07 12:00:00');

        Task::factory()->forTeam($team)->completed()->create([
            'summary' => 'Sort completed',
            'due_at' => '2026-12-01 10:00:00',
        ]);
        Task::factory()->forTeam($team)->cancelled()->create([
            'summary' => 'Sort cancelled',
            'due_at' => '2026-12-02 10:00:00',
        ]);
        Task::factory()->forTeam($team)->create([
            'summary' => 'Sort later open',
            'status' => TaskStatus::NeedsAction,
            'due_at' => '2026-12-20 10:00:00',
        ]);
        Task::factory()->forTeam($team)->create([
            'summary' => 'Sort soon open',
            'status' => TaskStatus::InProcess,
            'due_at' => '2026-12-10 10:00:00',
        ]);

        $this->actingAs($manager);
        Filament::setCurrentPanel('teams');
        Filament::setTenant($team);

        $results = $this->searchResults(TeamsTaskResource::class, 'Sort');

        $this->assertSame([
            'Sort soon open',
            'Sort later open',
            'Sort completed',
            'Sort cancelled',
        ], array_map(fn (GlobalSearchResult $result): string => $this->renderedText($result->title), $results));
    }

    public function test_news_search_lists_newest_published_first(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();

        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'News older',
            'published_at' => '2026-01-01 10:00:00',
        ]);
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'News newer',
            'published_at' => '2026-06-01 10:00:00',
        ]);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        $results = $this->searchResults(MemberNewsPostResource::class, 'News');

        $this->assertSame([
            'News newer',
            'News older',
        ], array_map(fn (GlobalSearchResult $result): string => $this->renderedText($result->title), $results));
    }

    public function test_qualification_search_lists_current_before_expired(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->travelTo('2026-12-07 12:00:00');

        Qualification::factory()->for($member)->scoutPermit([
            'restrictions' => 'ZxqOrder expired',
        ])->create(['expires_on' => '2025-01-01']);
        Qualification::factory()->for($member)->scoutPermit([
            'restrictions' => 'ZxqOrder later',
        ])->create(['expires_on' => '2028-06-01']);
        Qualification::factory()->for($member)->scoutPermit([
            'restrictions' => 'ZxqOrder sooner',
        ])->create(['expires_on' => '2027-03-01']);

        $this->actingAs($member);
        Filament::setCurrentPanel('member');

        $results = $this->searchResults(MemberQualificationResource::class, 'ZxqOrder');

        $this->assertCount(3, $results);
        $this->assertStringContainsString('1 Mar 2027', $this->searchDetails($results[0])[0]);
        $this->assertStringContainsString('1 Jun 2028', $this->searchDetails($results[1])[0]);
        $this->assertStringContainsString('1 Jan 2025', $this->searchDetails($results[2])[0]);
    }

    private function enableTasks(Team $team): void
    {
        $team->enableFeature(TeamFeature::Tasks);
        $team->save();
    }
}
