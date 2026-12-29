<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Resources\NewsPosts\NewsPostResource;
use App\Models\NewsPost;
use App\Models\Team;
use App\Models\User;
use App\Notifications\NewsPublishedNotification;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MobileNewsTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->member = User::factory()->teamMember($this->team)->create();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('mobile.news'))->assertRedirect();
        $this->get(route('mobile.data.news'))->assertRedirect();
    }

    public function test_list_shows_live_posts_from_the_members_teams_only(): void
    {
        $live = NewsPost::factory()->forTeam($this->team)->create(['title' => 'Wall reopens', 'published_at' => now()->subDay()]);
        $newer = NewsPost::factory()->forTeam($this->team)->create(['title' => 'New ropes', 'published_at' => now()->subHour()]);
        NewsPost::factory()->forTeam($this->team)->draft()->create(['title' => 'Draft plans']);
        $elsewhere = Team::factory()->create();
        NewsPost::factory()->forTeam($elsewhere)->published()->create(['title' => 'Other team news']);
        $this->member->notify(new NewsPublishedNotification($newer));

        $this->actingAs($this->member)
            ->get(route('mobile.news'))
            ->assertOk()
            ->assertSeeInOrder(['New ropes', __('New'), 'Wall reopens'])
            ->assertSeeHtml('href="'.route('mobile.news.show', [$this->team, $live]).'"')
            ->assertSeeHtml('data-mobile-prefetch="never"')
            ->assertDontSee('Draft plans')
            ->assertDontSee('Other team news');

        $data = $this->getJson(route('mobile.data.news'))->assertOk();
        $this->assertSame(['New ropes', 'Wall reopens'], array_column($data->json('posts'), 'title'));
        $this->assertSame([true, false], array_column($data->json('posts'), 'is_new'));
    }

    public function test_empty_state(): void
    {
        $this->actingAs($this->member)
            ->get(route('mobile.news'))
            ->assertOk()
            ->assertSee(__('No news has been published yet.'));
    }

    public function test_opening_a_post_renders_markdown_and_marks_its_notice_read(): void
    {
        $post = NewsPost::factory()->forTeam($this->team)->published()->create([
            'title' => 'Wall reopens',
            'body' => "The wall is **open** again.\n\n<script>alert(1)</script>",
        ]);
        $this->member->notify(new NewsPublishedNotification($post));

        $this->actingAs($this->member)
            ->get(route('mobile.news.show', [$this->team, $post]))
            ->assertOk()
            ->assertSee('Wall reopens')
            ->assertSeeHtml('<strong>open</strong>')
            ->assertSeeHtml('data-mobile-share')
            ->assertDontSeeHtml('<script>alert(1)</script>');

        $this->assertSame(0, $this->member->unreadNotifications()->count());

        $this->getJson(route('mobile.data.news.show', [$this->team, $post]))
            ->assertOk()
            ->assertJsonPath('post.title', 'Wall reopens')
            ->assertJsonPath('post.share.title', 'Wall reopens')
            ->assertJsonPath('post.share.url', $post->memberUrl());
    }

    public function test_another_teams_post_and_suspended_members_are_refused(): void
    {
        $elsewhere = Team::factory()->create();
        $foreign = NewsPost::factory()->forTeam($elsewhere)->published()->create();

        $this->actingAs($this->member)
            ->get(route('mobile.news.show', [$elsewhere, $foreign]))
            ->assertForbidden();

        $post = NewsPost::factory()->forTeam($this->team)->published()->create();

        $this->get('/m/news/'.$elsewhere->slug.'/'.$post->slug)->assertNotFound();

        $suspended = User::factory()->teamMember($this->team)->suspended()->create();

        $this->actingAs($suspended)
            ->get(route('mobile.news'))
            ->assertForbidden();
        $this->get(route('mobile.news.show', [$this->team, $post]))->assertForbidden();
    }

    public function test_a_draft_seen_by_its_manager_leaves_for_the_full_site(): void
    {
        $manager = User::factory()->teamManager($this->team)->create();
        $draft = NewsPost::factory()->forTeam($this->team)->draft()->create();

        $this->actingAs($manager)
            ->get(route('mobile.news.show', [$this->team, $draft]))
            ->assertRedirect(MobileUrl::fullSite($draft->memberUrl()));

        $this->getJson(route('mobile.data.news.show', [$this->team, $draft]))->assertNotFound();
    }

    public function test_more_menu_opens_news_in_app(): void
    {
        $this->actingAs($this->member)
            ->get(route('mobile.more'))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.news').'"');
    }

    public function test_filament_news_urls_map_to_mobile_and_back(): void
    {
        $post = NewsPost::factory()->forTeam($this->team)->published()->create();
        $filament = $post->memberUrl();
        $mobile = MobileUrl::toMobile($filament);

        $this->assertSame(route('mobile.news.show', [$this->team, $post], absolute: false), $mobile);
        $this->assertSame($filament, MobileUrl::toFilament($mobile));
        $this->assertSame('/m/news', MobileUrl::toMobile(NewsPostResource::getUrl(panel: 'member')));
        $this->assertSame(NewsPostResource::getUrl(panel: 'member'), MobileUrl::toFilament(route('mobile.news')));
    }
}
