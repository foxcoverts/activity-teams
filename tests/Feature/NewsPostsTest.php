<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MailChannel;
use App\Enums\MailGroup;
use App\Enums\MembershipRole;
use App\Filament\Member\Clusters\Account;
use App\Filament\Member\Pages\Feeds;
use App\Filament\Member\Resources\NewsPosts\NewsPostResource as MemberNewsPostResource;
use App\Filament\Member\Resources\NewsPosts\Pages\ListNewsPosts as MemberListNewsPosts;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Teams\Resources\NewsPosts\NewsPostResource;
use App\Filament\Teams\Resources\NewsPosts\Pages\EditNewsPost;
use App\Filament\Teams\Resources\NewsPosts\Pages\ListNewsPosts;
use App\Filament\Teams\Resources\NewsPosts\Pages\ViewNewsPost;
use App\Jobs\NotifyDueNewsPosts;
use App\Mail\NewsPostMail;
use App\Models\NewsPost;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use App\Support\CombinedDigest;
use App\Support\MailPreference;
use App\Support\MemberDashboard;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NewsPostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('teams');
    }

    public function test_news_posts_list_shows_posts_and_hides_trashed_by_default(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $posts = NewsPost::factory()->forTeam($team)->count(4)->create();
        $trashedPosts = NewsPost::factory()->forTeam($team)->trashed()->count(3)->create();

        Livewire::test(ListNewsPosts::class)
            ->assertSuccessful()
            ->assertSeeText($posts->pluck('title')->all())
            ->assertSeeText($posts->map(fn ($post) => $post->getStatus()->getLabel())->all())
            ->assertSeeText($posts->pluck('published_at')->all())
            ->assertDontSeeText($trashedPosts->pluck('title')->all());
    }

    public function test_create_and_edit_actions_link_to_news_post_pages(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        $post = NewsPost::factory()->forTeam($team)->create();

        $this->actingAs($manager);

        Livewire::test(ListNewsPosts::class)
            ->assertActionHasUrl(
                'create',
                NewsPostResource::getUrl('create', panel: 'teams', tenant: $team),
            );

        Livewire::test(ViewNewsPost::class, ['record' => $post->getRouteKey()])
            ->assertActionHasUrl(
                'edit',
                NewsPostResource::getUrl('edit', ['record' => $post], panel: 'teams', tenant: $team),
            );
    }

    /**
     * @return \Iterator<int, string[]>
     */
    public static function provideNewsPostStatuses(): \Iterator
    {
        yield ['draft', 'Draft'];
        yield ['published', 'Published'];
        yield ['scheduled', 'Scheduled'];
    }

    /** @param  'draft'|'published'|'scheduled'  $status */
    #[DataProvider('provideNewsPostStatuses')]
    public function test_news_posts_list_shows_fields(string $status, string $label): void
    {
        $this->freezeTime();

        $manager = User::factory()->teamManager()->create([
            'name' => 'John Smith',
        ]);
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $post = NewsPost::factory()->forTeam($team)->{$status}()->create([
            'title' => $label.' News Post',
            'author_id' => $manager->id,
        ]);

        $formattedPublishedAt = match ($status) {
            'draft' => '',
            'published', 'scheduled' => $post->published_at->since(),
        };

        Livewire::test(ListNewsPosts::class)
            ->assertSuccessful()
            ->assertSeeText([
                $post->title,
                $label.' News Post',
                $label,
                $formattedPublishedAt,
            ])
            ->assertSee('by')
            ->assertSee('John Smith')
            ->assertSeeHtml('fi-avatar')
            ->assertSeeHtml('text-xl font-semibold');
    }

    public function test_news_posts_list_filters_trashed_posts(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        // Filter & sort: trashed & deleted_at

        $posts = NewsPost::factory()->forTeam($team)->count(10)->create();
        $trashedPosts = NewsPost::factory()->forTeam($team)->trashed()->count(10)->create();

        Livewire::test(ListNewsPosts::class)
            ->set('tableRecordsPerPage', 25)
            ->assertSuccessful()
            ->filterTable('trashed', '1') // with deleted records
            ->assertSeeText('Deleted')
            ->assertSeeText($posts->pluck('title')->all())
            ->assertSeeText($trashedPosts->pluck('title')->all())
            ->filterTable('trashed', '0') // only deleted records
            ->assertSeeText('Deleted')
            ->assertDontSeeText($posts->pluck('title')->all())
            ->assertSeeText($trashedPosts->pluck('title')->all());
    }

    public function test_news_posts_list_can_be_filtered_by_status(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $draftPosts = NewsPost::factory()->forTeam($team)->draft()->count(5)->create();
        $publishedPosts = NewsPost::factory()->forTeam($team)->published()->count(5)->create();
        $scheduledPosts = NewsPost::factory()->forTeam($team)->scheduled()->count(5)->create();

        Livewire::test(ListNewsPosts::class)
            ->assertSuccessful()
            ->filterTable('status', 'draft')
            ->assertSeeText($draftPosts->pluck('title')->all())
            ->assertDontSeeText($publishedPosts->pluck('title')->all())
            ->assertDontSeeText($scheduledPosts->pluck('title')->all())
            ->filterTable('status', 'published')
            ->assertDontSeeText($draftPosts->pluck('title')->all())
            ->assertSeeText($publishedPosts->pluck('title')->all())
            ->assertDontSeeText($scheduledPosts->pluck('title')->all())
            ->filterTable('status', 'scheduled')
            ->assertDontSeeText($draftPosts->pluck('title')->all())
            ->assertDontSeeText($publishedPosts->pluck('title')->all())
            ->assertSeeText($scheduledPosts->pluck('title')->all());
    }

    public function test_news_posts_view_can_publish_draft_post(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $draftPost = NewsPost::factory()->forTeam($team)->draft()->create();
        $this->freezeTime();

        Livewire::test(ViewNewsPost::class, ['record' => $draftPost->slug])
            ->assertSuccessful()
            ->assertSee($manager->name)
            ->assertDontSee('By '.$manager->name)
            ->assertSee('Draft')
            ->assertActionVisible('publish')
            ->assertActionHidden('republish')
            ->callAction('publish')
            ->assertSee('Published');

        $this->assertEqualsWithDelta(now(), $draftPost->fresh()->published_at, 1);
    }

    public function test_news_posts_view_can_schedule_draft_post(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $draftPost = NewsPost::factory()->forTeam($team)->draft()->create();
        $this->freezeTime();

        $scheduledAt = now()->addDays(2)->seconds(0);

        Livewire::test(ViewNewsPost::class, ['record' => $draftPost->slug])
            ->assertSuccessful()
            ->assertSchemaStateSet([
                'published_at' => null,
            ])
            ->assertSee($manager->name)
            ->assertDontSee('By '.$manager->name)
            ->assertSee('Draft')
            ->callAction('schedule', [
                'published_at' => $scheduledAt,
            ])
            ->assertSee('Scheduled');

        $this->assertEqualsWithDelta($scheduledAt, $draftPost->fresh()->published_at, 1);
    }

    public function test_news_posts_view_can_unpublish_published_post(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $publishedPost = NewsPost::factory()->forTeam($team)->published()->create();
        $this->freezeTime();

        Livewire::test(ViewNewsPost::class, ['record' => $publishedPost->slug])
            ->assertSuccessful()
            ->assertSee('Published')
            ->callAction('unpublish')
            ->assertSee('Draft');

        $this->assertNull($publishedPost->fresh()->published_at);
    }

    public function test_news_posts_view_can_unpublish_scheduled_post(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $scheduledPost = NewsPost::factory()->forTeam($team)->scheduled()->create();
        $this->freezeTime();

        Livewire::test(ViewNewsPost::class, ['record' => $scheduledPost->slug])
            ->assertSuccessful()
            ->assertSee('Scheduled')
            ->callAction('unpublish')
            ->assertSee('Draft');

        $this->assertNull($scheduledPost->fresh()->published_at);
    }

    public function test_news_posts_view_renders_the_body_as_markdown(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $post = NewsPost::factory()->forTeam($team)->published()->create([
            'body' => "Meet at the **wall**.\n\n- Bring shoes",
        ]);

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->assertSuccessful()
            ->assertSeeHtml('<strong>wall</strong>')
            ->assertSeeHtml('<li>Bring shoes</li>');
    }

    public function test_publish_and_republish_are_never_both_visible(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();

        $this->actingAs($manager);

        $draft = NewsPost::factory()->forTeam($team)->draft()->create();

        Livewire::test(ViewNewsPost::class, ['record' => $draft->slug])
            ->assertActionVisible('publish')
            ->assertActionVisible('schedule')
            ->assertActionHidden('republish')
            ->assertActionHidden('unpublish');

        $notifiedDraft = NewsPost::factory()->forTeam($team)->draft()->notified()->create();

        Livewire::test(ViewNewsPost::class, ['record' => $notifiedDraft->slug])
            ->assertActionHidden('publish')
            ->assertActionVisible('republish')
            ->assertActionVisible('schedule')
            ->assertActionHidden('unpublish');

        $scheduled = NewsPost::factory()->forTeam($team)->scheduled()->create();

        Livewire::test(ViewNewsPost::class, ['record' => $scheduled->slug])
            ->assertActionHidden('publish')
            ->assertActionHidden('republish')
            ->assertActionHidden('schedule')
            ->assertActionVisible('unpublish');

        $live = NewsPost::factory()->forTeam($team)->published()->notified()->create();

        Livewire::test(ViewNewsPost::class, ['record' => $live->slug])
            ->assertActionHidden('publish')
            ->assertActionHidden('republish')
            ->assertActionHidden('schedule')
            ->assertActionVisible('unpublish');
    }

    public function test_unpublish_of_a_scheduled_post_returns_it_to_draft_without_notifying(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $member = User::factory()->teamMember($team)->create();

        $this->actingAs($manager);

        $scheduled = NewsPost::factory()->forTeam($team)->scheduled()->create();
        $this->freezeTime();

        Livewire::test(ViewNewsPost::class, ['record' => $scheduled->slug])
            ->callAction('unpublish');

        $scheduled->refresh();
        $this->assertNull($scheduled->published_at);
        $this->assertNull($scheduled->notified_at);
        $this->assertSame(0, $member->notifications()->count());
    }

    public function test_republish_without_send_update_does_not_write_a_second_inbox_row(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        $post = NewsPost::factory()->forTeam($team)->draft()->create();

        $this->actingAs($manager);
        $this->freezeTime();

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->callAction('publish');

        $originalIds = $member->notifications()->pluck('id')->all();
        $this->assertCount(1, $originalIds);

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->callAction('unpublish')
            ->assertActionVisible('republish')
            ->assertActionHidden('publish')
            ->callAction('republish', ['send_update' => false]);

        $this->assertSame($originalIds, $member->notifications()->pluck('id')->all());
        $this->assertInstanceOf(Carbon::class, $post->fresh()->published_at);
        $this->assertInstanceOf(Carbon::class, $post->fresh()->notified_at);
    }

    public function test_republish_with_send_update_writes_a_new_inbox_row(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        $post = NewsPost::factory()->forTeam($team)->draft()->create();

        $this->actingAs($manager);
        $this->freezeTime();

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->callAction('publish');

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->callAction('unpublish')
            ->callAction('republish', ['send_update' => true]);

        $this->assertSame(2, $member->notifications()->count());
    }

    public function test_past_dated_save_stamps_notified_at_and_the_due_job_notifies_nobody(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        $post = NewsPost::factory()->forTeam($team)->draft()->create([
            'title' => 'Retrospective post',
        ]);

        $this->actingAs($manager);
        $this->freezeTime();
        $publishedAt = now()->subDays(3)->seconds(0);

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->callAction('schedule', [
                'published_at' => $publishedAt,
                'confirm_past' => true,
            ]);

        $post->refresh();
        $this->assertEqualsWithDelta($publishedAt, $post->published_at, 1);
        $this->assertEqualsWithDelta($publishedAt, $post->notified_at, 1);

        (new NotifyDueNewsPosts)->handle();

        $this->assertSame(0, $member->notifications()->count());

        Filament::setCurrentPanel('member');
        $this->actingAs($member)
            ->get(MemberNewsPostResource::getUrl('index', panel: 'member'))
            ->assertOk()
            ->assertSee('Retrospective post');
    }

    public function test_future_schedule_is_absent_from_the_feed_until_it_is_due(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        $post = NewsPost::factory()->forTeam($team)->draft()->create([
            'title' => 'Later news',
        ]);

        $this->actingAs($manager);
        $this->freezeTime();
        $scheduledAt = now()->addDays(2)->seconds(0);

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->callAction('schedule', [
                'published_at' => $scheduledAt,
            ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member)
            ->get(MemberNewsPostResource::getUrl('index', panel: 'member'))
            ->assertOk()
            ->assertDontSee('Later news');

        $this->travelTo($scheduledAt);
        (new NotifyDueNewsPosts)->handle();

        $this->actingAs($member)
            ->get(MemberNewsPostResource::getUrl('index', panel: 'member'))
            ->assertOk()
            ->assertSee('Later news');
        $this->assertSame(1, $member->notifications()->count());
        $this->assertInstanceOf(Carbon::class, $post->fresh()->notified_at);
    }

    public function test_members_see_an_article_feed_isolated_by_team(): void
    {
        $teamA = Team::factory()->create(['name' => 'Alpha', 'slug' => 'alpha']);
        $teamB = Team::factory()->create(['name' => 'Bravo', 'slug' => 'bravo']);
        $managerA = User::factory()->teamManager($teamA)->create(['name' => 'Ada Manager']);
        $memberA = User::factory()->teamMember($teamA)->create();
        $memberB = User::factory()->teamMember($teamB)->create();
        $post = NewsPost::factory()->forTeam($teamA)->published()->create([
            'title' => 'Alpha wall night',
            'body' => "## Office Keys\n\nBring **shoes** and a bottle.",
            'author_id' => $managerA->id,
        ]);

        Filament::setCurrentPanel('member');

        $this->actingAs($memberA)
            ->get(MemberNewsPostResource::getUrl('index', panel: 'member'))
            ->assertOk()
            ->assertSee('Alpha wall night')
            ->assertSee('Ada Manager')
            ->assertSee('Alpha')
            ->assertSee('Bring shoes and a bottle.')
            ->assertSee(__('Read more...'))
            ->assertSeeHtml('<article')
            ->assertSeeHtml('fi-section')
            ->assertDontSeeHtml('fi-ta')
            ->assertSeeInOrder(['News', 'List']);

        $this->actingAs($memberA)
            ->get($post->memberUrl())
            ->assertOk()
            ->assertSee('Alpha wall night')
            ->assertSeeHtml('<h2>Office Keys</h2>')
            ->assertSeeHtml('<strong>shoes</strong>')
            ->assertSeeHtml('fi-prose')
            ->assertSeeInOrder(['News', 'Alpha', 'Alpha wall night', 'View'])
            ->assertDontSeeHtml('/news?team=');

        $this->actingAs($memberB)
            ->get($post->memberUrl())
            ->assertNotFound();

        $this->actingAs($memberA);

        Livewire::test(MemberListNewsPosts::class)
            ->assertSuccessful()
            ->assertSee('Alpha wall night');

        $memberA->forceFill(['feed_token' => User::generateToken()])->save();
        $memberB->forceFill(['feed_token' => User::generateToken()])->save();

        $this->get(route('news.atom', $memberA))
            ->assertOk()
            ->assertSeeHtml('Alpha wall night');
        $this->get(route('news.rss', $memberA))
            ->assertOk()
            ->assertSeeHtml('Alpha wall night');
        $this->get(route('news.atom', $memberB))
            ->assertOk()
            ->assertDontSeeHtml('Alpha wall night');
    }

    public function test_the_member_news_list_has_no_team_filter_and_skips_drafts(): void
    {
        $alpha = Team::factory()->create(['name' => 'Alpha']);
        $bravo = Team::factory()->create(['name' => 'Bravo']);
        $member = User::factory()->teamMember($alpha)->create();
        $bravo->grant($member, MembershipRole::Member);

        NewsPost::factory()->forTeam($alpha)->published()->create(['title' => 'Alpha wall night']);
        NewsPost::factory()->forTeam($bravo)->draft()->create(['title' => 'Bravo draft']);

        Filament::setCurrentPanel('member');

        $this->actingAs($member)
            ->get(MemberNewsPostResource::getUrl('index', panel: 'member'))
            ->assertOk()
            ->assertSee('Alpha wall night')
            ->assertDontSee('Bravo draft')
            ->assertDontSee('Filter by team');
    }

    public function test_managers_see_status_and_trashed_filters_on_the_team_news_list(): void
    {
        $manager = User::factory()->teamManager()->create();

        $this->actingAs($manager);

        Livewire::test(ListNewsPosts::class)
            ->assertSuccessful()
            ->assertTableFilterVisible('status')
            ->assertTableFilterExists('status', fn (EnumSelectFilter $filter): bool => array_keys($filter->getFormField()->getOptions()) === ['draft', 'scheduled', 'published'])
            ->assertTableFilterVisible('trashed');
    }

    public function test_team_members_do_not_see_news_filters_on_the_team_list(): void
    {
        $team = Team::factory()->create();
        $member = User::factory()->teamMember($team)->create();

        Filament::setCurrentPanel('teams');
        $this->actingAs($member);

        Livewire::test(ListNewsPosts::class)
            ->assertSuccessful()
            ->assertTableFilterHidden('status')
            ->assertTableFilterHidden('trashed')
            ->assertDontSeeText(__('Filters'));
    }

    public function test_the_member_news_list_has_no_table_filters(): void
    {
        $team = Team::factory()->create(['name' => 'Alpha']);
        $member = User::factory()->teamMember($team)->create();
        NewsPost::factory()->forTeam($team)->published()->create(['title' => 'Alpha wall night']);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        Livewire::test(MemberListNewsPosts::class)
            ->assertSuccessful()
            ->assertSee('Alpha wall night')
            ->assertSee('Alpha')
            ->assertDontSeeText(__('Filters'))
            ->assertDontSeeText(__('Draft'))
            ->assertDontSeeText(__('Scheduled'));

        $this->assertSame(
            [],
            array_keys(Livewire::test(MemberListNewsPosts::class)->instance()->getTable()->getFilters()),
        );
    }

    public function test_past_members_lose_team_news_from_feeds_and_member_list(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        $other = Team::factory()->create(['name' => 'Other']);
        $other->grant($member, MembershipRole::Member);

        $leftPost = NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Left team news',
            'published_at' => now()->subDay(),
        ]);
        NewsPost::factory()->forTeam($other)->published()->create([
            'title' => 'Still a member news',
            'published_at' => now()->subHours(2),
        ]);

        $member->forceFill(['feed_token' => User::generateToken()])->save();
        $team->recordLeft($member);

        Filament::setCurrentPanel('member');

        $this->actingAs($member)
            ->get(MemberNewsPostResource::getUrl('index', panel: 'member'))
            ->assertOk()
            ->assertDontSee('Left team news')
            ->assertSee('Still a member news');

        Livewire::test(MemberListNewsPosts::class)
            ->assertSuccessful()
            ->assertDontSee('Left team news')
            ->assertSee('Still a member news');

        $this->get(route('news.atom', $member))
            ->assertOk()
            ->assertDontSeeHtml('Left team news')
            ->assertSeeHtml('Still a member news');
        $this->get(route('news.rss', $member))
            ->assertOk()
            ->assertDontSeeHtml('Left team news')
            ->assertSeeHtml('Still a member news');

        $this->get($leftPost->memberUrl())->assertNotFound();

        $this->assertNull((new MemberDashboard($member, $team))->latestNews());
        $this->assertSame(
            'Still a member news',
            (new MemberDashboard($member))->latestNews()?->title,
        );
    }

    public function test_the_team_news_list_shows_the_newest_post_first(): void
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->firstOrFail();
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Older post',
            'published_at' => now()->subDays(2),
        ]);
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Newer post',
            'published_at' => now()->subHour(),
        ]);

        $this->actingAs($manager);

        Livewire::test(ListNewsPosts::class)
            ->assertSeeInOrder(['Newer post', 'Older post']);
    }

    public function test_the_member_news_list_shows_the_newest_post_first(): void
    {
        [, $team, $member] = $this->newsActors();
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Older post',
            'published_at' => now()->subDays(2),
        ]);
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Newer post',
            'published_at' => now()->subHour(),
        ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        Livewire::test(MemberListNewsPosts::class)
            ->assertSeeInOrder(['Newer post', 'Older post']);
    }

    public function test_atom_feed_lists_posts_newest_first(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Older post',
            'published_at' => now()->subDays(2),
        ]);
        NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Newer post',
            'published_at' => now()->subHour(),
        ]);

        $member->forceFill(['feed_token' => User::generateToken()])->save();

        $this->get(route('news.atom', $member))
            ->assertOk()
            ->assertSeeHtmlInOrder(['Newer post', 'Older post']);
    }

    public function test_first_publish_writes_inbox_and_opted_out_members_keep_the_row_and_feed(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        MailPreference::save($member, MailGroup::News, [
            MailChannel::NewsMail->value => '0',
        ]);
        $post = NewsPost::factory()->forTeam($team)->draft()->create([
            'title' => 'Quiet publish',
        ]);

        $this->actingAs($manager);
        $this->freezeTime();

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->assertSuccessful()
            ->callAction('publish');

        $this->assertSame(1, $member->notifications()->count());
        $row = $member->notifications()->first();
        $this->assertSame('Quiet publish', $row->data['title']);
        $this->assertSame(
            $manager->name.' published this for '.$team->name.'.',
            $row->data['body']
        );
        $this->assertNotNull($row->data['url']);

        Mail::fake();
        resolve(CombinedDigest::class)->send($member);
        Mail::assertNothingOutgoing();

        Filament::setCurrentPanel('member');
        $member->forceFill(['feed_token' => User::generateToken()])->save();

        $this->actingAs($member)
            ->get(MemberNewsPostResource::getUrl('index', panel: 'member'))
            ->assertOk()
            ->assertSee('Quiet publish');
        $this->get(route('news.atom', $member))
            ->assertOk()
            ->assertSeeHtml('Quiet publish');
    }

    public function test_digest_sends_existing_news_mail_for_a_single_outstanding_item(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        $post = NewsPost::factory()->forTeam($team)->draft()->create([
            'title' => 'Digest news',
        ]);

        $this->actingAs($manager);
        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->callAction('publish');

        resolve(CombinedDigest::class)->send($member);

        /** @var ArrayTransport $transport */
        $transport = resolve(Factory::class)->mailer()->getSymfonyTransport();

        $sent = $transport->messages();
        $this->assertCount(1, $sent);
        $message = $sent->first()->getOriginalMessage();
        $this->assertStringContainsString('Digest news', $message->getSubject());
        $row = $member->notifications()->first();
        $this->assertNull($row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
    }

    public function test_news_mail_has_list_unsubscribe_and_signed_post_mutes_news_mail(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        $post = NewsPost::factory()->forTeam($team)->published()->create();
        MailPreference::tokenFor($member);

        $mail = new NewsPostMail($post, $member);
        $this->assertArrayHasKey('List-Unsubscribe', $mail->headers()->text);
        $this->assertSame('List-Unsubscribe=One-Click', $mail->headers()->text['List-Unsubscribe-Post']);

        $url = URL::signedRoute('mail-preferences.unsubscribe', [
            'user' => $member,
            'group' => MailGroup::News,
        ]);

        $this->get($url)->assertOk();
        $this->assertNull($member->fresh()->mail_preferences);

        $this->post($url)->assertOk();
        $this->assertFalse($member->refresh()->mail_preferences[MailChannel::NewsMail->value]);
    }

    public function test_regenerating_feed_token_stops_atom_rss_and_ics(): void
    {
        [$manager, $team, $member] = $this->newsActors();
        NewsPost::factory()->forTeam($team)->published()->create(['title' => 'Feed item']);
        $member->forceFill(['feed_token' => User::generateToken()])->save();

        $atom = route('news.atom', $member);
        $rss = route('news.rss', $member);
        $ics = route('booking.ics', $member);
        $tasks = route('task.ics', $member);
        $everything = route('calendar.everything.ics', $member);

        $this->get($atom)->assertOk()->assertSeeHtml('Feed item');
        $this->get($rss)->assertOk();
        $this->get($ics)->assertOk();
        $this->get($tasks)->assertOk();
        $this->get($everything)->assertOk();

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        Livewire::test(Feeds::class)
            ->callAction('regenerate');

        $member->refresh();

        $this->get($atom)->assertUnauthorized();
        $this->get($rss)->assertUnauthorized();
        $this->get($ics)->assertUnauthorized();
        $this->get($tasks)->assertUnauthorized();
        $this->get($everything)->assertUnauthorized();
        $this->get(route('news.atom', $member))->assertOk();
        $this->assertSame(Account::class, Feeds::getCluster());
    }

    public function test_authenticated_panel_pages_emit_alternate_feed_links(): void
    {
        $member = User::factory()->teamMember()->create([
            'feed_token' => User::generateToken(),
        ]);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSeeHtml('rel="alternate"')
            ->assertSeeHtml('type="application/atom+xml"')
            ->assertSeeHtml('type="application/rss+xml"')
            ->assertSeeHtml('type="text/calendar"')
            ->assertSeeHtml(route('news.atom', $member))
            ->assertSeeHtml(route('booking.ics', $member))
            ->assertSeeHtml(route('booking.rota.ics', $member))
            ->assertSeeHtml(route('task.ics', $member))
            ->assertSeeHtml(route('calendar.everything.ics', $member));

        Livewire::test(Feeds::class)
            ->callAction('regenerate');
        $member->refresh();

        $this->get('/dashboard')
            ->assertOk()
            ->assertSeeHtml(route('news.atom', $member));

        auth()->logout();
        $this->flushSession();

        $this->get('/login')
            ->assertOk()
            ->assertDontSeeHtml('application/atom+xml');
    }

    public function test_due_news_job_is_scheduled_every_minute_without_overlapping(): void
    {
        $event = collect(resolve(Schedule::class)->events())
            ->first(fn (object $event): bool => str_contains((string) $event->description, 'NotifyDueNewsPosts'));

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_members_lose_news_nav_when_there_is_no_published_post_and_managers_keep_it(): void
    {
        [$manager, $team, $member] = $this->newsActors();

        $this->actingAs($member);
        Filament::setTenant($team);
        $this->assertFalse(NewsPostResource::shouldRegisterNavigation());
        $this->assertFalse($team->hasNewsForNavigation());

        $this->actingAs($manager);
        Filament::setTenant($team);
        $this->assertTrue(NewsPostResource::shouldRegisterNavigation());

        NewsPost::factory()->forTeam($team)->create([
            'published_at' => null,
        ]);
        $team = $team->fresh();

        $this->actingAs($member);
        Filament::setTenant($team);
        $this->assertInstanceOf(Team::class, $team);
        $this->assertFalse($team->hasNewsForNavigation());
        $this->assertFalse(NewsPostResource::shouldRegisterNavigation());

        NewsPost::factory()->forTeam($team)->create([
            'published_at' => now()->subHour(),
        ]);
        $team = $team->fresh();

        $this->actingAs($member);
        Filament::setTenant($team);
        $this->assertInstanceOf(Team::class, $team);
        $this->assertTrue($team->hasNewsForNavigation());
        $this->assertTrue(NewsPostResource::shouldRegisterNavigation());
    }

    public function test_the_news_view_shows_a_horizontal_author_byline_with_avatar_and_time(): void
    {
        $manager = User::factory()->teamManager()->create([
            'name' => 'Ada Manager',
            'timezone' => 'Europe/London',
        ]);
        $team = $manager->managedTeams()->firstOrFail();
        $publishedAt = now()->subHours(3);
        $post = NewsPost::factory()->forTeam($team)->published()->create([
            'author_id' => $manager->id,
            'published_at' => $publishedAt,
            'title' => 'Avatar byline post',
        ]);

        $this->actingAs($manager);
        Filament::setTenant($team);

        $avatarUrl = (string) $manager->getFilamentAvatarUrl();
        $relative = $publishedAt->timezone('Europe/London')->diffForHumans();

        Livewire::test(ViewNewsPost::class, ['record' => $post->slug])
            ->assertSuccessful()
            ->assertSee('by')
            ->assertSee('Ada Manager')
            ->assertSee($relative)
            ->assertSee('Published')
            ->assertDontSee('By Ada Manager')
            ->assertSeeHtml('fi-avatar')
            ->assertSee(str_replace('&', '&amp;', $avatarUrl), false);
    }

    public function test_the_news_author_select_shows_person_avatars(): void
    {
        $manager = User::factory()->teamManager()->create(['name' => 'Ada Author']);
        $team = $manager->managedTeams()->firstOrFail();
        $post = NewsPost::factory()->forTeam($team)->draft()->create([
            'author_id' => $manager->id,
        ]);
        $avatarUrl = Avatars::userUrl($manager, 64);

        $this->actingAs($manager);
        Filament::setTenant($team);

        Livewire::test(EditNewsPost::class, ['record' => $post->getRouteKey()])
            ->assertSchemaComponentExists('author_id', checkComponentUsing: function (Select $select) use ($manager, $avatarUrl): bool {
                $label = $select->getOptionLabelFromRecord($manager);

                return str_contains($label, 'Ada Author')
                    && str_contains($label, e($avatarUrl));
            });
    }

    /**
     * @return array{0: User, 1: Team, 2: User}
     */
    private function newsActors(): array
    {
        $manager = User::factory()->teamManager()->create();
        $team = $manager->managedTeams()->first();
        $member = User::factory()->teamMember($team)->create();

        return [$manager, $team, $member];
    }
}
