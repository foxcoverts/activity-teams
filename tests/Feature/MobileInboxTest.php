<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TaskAttendeeStatus;
use App\Filament\Member\Pages\NotificationSettings;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\BookingInvitationNotification;
use App\Notifications\NewsPublishedNotification;
use App\Notifications\TaskInvitationNotification;
use App\Support\Mobile\StickyFullSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class MobileInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_lists_notices_and_links_settings_on_full_site(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));

        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member);

        $this->get(route('mobile.inbox'))
            ->assertOk()
            ->assertSeeHtml($row->data['title'])
            ->assertSeeHtml('href="'.route('mobile.inbox.show', $row).'" data-mobile-prefetch="never"')
            ->assertSeeHtml('data-mobile-ptr-mode="inbox"')
            ->assertSeeHtml('data-mobile-inbox-url="'.route('mobile.data.inbox').'"')
            ->assertSeeHtml(NotificationSettings::getUrl(panel: 'member'))
            ->assertSeeHtml(__('Notification settings'))
            ->assertSeeHtml('data-mobile-inbox-badge')
            ->assertSeeHtml('data-count="1"')
            ->assertSeeHtml('aria-label="'.__('Inbox').' ('.trans_choice(':count unread notification|:count unread notifications', 1, ['count' => 1]).')"');
    }

    public function test_inbox_tab_hides_the_unread_badge_when_nothing_is_unread(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $html = $this->get(route('mobile.home'))
            ->assertOk()
            ->content();

        $this->assertMatchesRegularExpression(
            '/data-mobile-inbox-badge[^>]*data-count="0"[^>]*hidden|data-mobile-inbox-badge[^>]*hidden[^>]*data-count="0"/',
            $html,
        );
        $this->assertStringNotContainsString('unread notification', $html);
    }

    public function test_home_shows_the_inbox_tab_unread_count(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));

        $this->actingAs($member);

        $this->get(route('mobile.home'))
            ->assertOk()
            ->assertSeeHtml('data-count="1"')
            ->assertSeeHtml('aria-label="'.__('Inbox').' ('.trans_choice(':count unread notification|:count unread notifications', 1, ['count' => 1]).')"');
    }

    public function test_opening_the_last_unread_notice_clears_the_inbox_tab_badge(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));

        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member);

        $this->get(route('mobile.inbox.show', $row))
            ->assertRedirect(route('mobile.booking', $booking));

        $html = $this->get(route('mobile.booking', $booking))
            ->assertOk()
            ->content();

        $this->assertMatchesRegularExpression(
            '/data-mobile-inbox-badge[^>]*data-count="0"[^>]*hidden|data-mobile-inbox-badge[^>]*hidden[^>]*data-count="0"/',
            $html,
        );
        $this->assertStringNotContainsString('unread notification', $html);
    }

    public function test_opening_a_booking_invite_marks_it_read_and_lands_on_mobile_booking(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $member->notify(new BookingInvitationNotification($booking));

        $row = $member->notifications()->firstOrFail();
        $this->assertNull($row->read_at);

        $this->actingAs($member);

        $this->get(route('mobile.inbox.show', $row))
            ->assertRedirect(route('mobile.booking', $booking));

        $row->refresh();
        $this->assertInstanceOf(Carbon::class, $row->read_at);
        $this->assertInstanceOf(Carbon::class, $row->digest_notified_at);
        $this->assertFalse(StickyFullSite::enabled());
    }

    public function test_opening_a_news_notice_stays_on_mobile(): void
    {
        $member = User::factory()->teamMember()->create();
        $team = $member->teams()->firstOrFail();
        $post = NewsPost::factory()->forTeam($team)->published()->create([
            'title' => 'Mobile inbox news',
        ]);
        $member->notify(new NewsPublishedNotification($post));

        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member);

        $this->get(route('mobile.inbox.show', $row))
            ->assertRedirect('/m/news/'.$team->slug.'/'.$post->slug);

        $this->assertFalse(StickyFullSite::enabled());
        $this->assertInstanceOf(Carbon::class, $row->fresh()->read_at);
    }

    public function test_opening_a_task_notice_stays_in_the_app(): void
    {
        $team = Team::factory()->withTasks()->create();
        $member = User::factory()->teamMember($team)->create();
        $task = Task::factory()->forTeam($team)->create();
        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $member->id,
            'status' => TaskAttendeeStatus::NeedsAction,
        ]);
        $member->notify(new TaskInvitationNotification($task->fresh(['team'])));

        $row = $member->notifications()->firstOrFail();

        $this->actingAs($member);

        $this->get(route('mobile.inbox.show', $row))
            ->assertRedirect('/m/tasks/'.$task->getKey());

        $this->assertFalse(StickyFullSite::enabled());
        $this->assertInstanceOf(Carbon::class, $row->fresh()->read_at);
    }

    public function test_another_members_notice_is_not_found(): void
    {
        $owner = User::factory()->teamMember()->create();
        $outsider = User::factory()->teamMember()->create();
        $team = $owner->teams()->firstOrFail();
        $booking = Booking::factory()->forTeam($team)->confirmed()->create();
        $owner->notify(new BookingInvitationNotification($booking));

        $row = $owner->notifications()->firstOrFail();

        $this->actingAs($outsider);

        $this->get(route('mobile.inbox.show', $row))
            ->assertNotFound();
    }

    public function test_empty_inbox_shows_full_site_escape(): void
    {
        $member = User::factory()->teamMember()->create();

        $this->actingAs($member);

        $this->get(route('mobile.inbox'))
            ->assertOk()
            ->assertSeeHtml(__('Nothing in your inbox right now.'))
            ->assertSeeHtml(__('Open on full site'));
    }
}
