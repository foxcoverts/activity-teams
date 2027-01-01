<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingAttendeeStatus;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TeamFeature;
use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboard;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\TaskAttendance;
use App\Models\Team;
use App\Models\User;
use App\Notifications\LeadNeededNotification;
use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\StickyFullSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class MobileHomeTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-03 12:00:00');

        $this->member = User::factory()->teamMember()->create();
        $this->team = $this->member->teams()->firstOrFail();
        $this->actingAs($this->member);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function booking(string $start, ?BookingAttendeeStatus $status, array $attributes = []): Booking
    {
        $booking = Booking::factory()
            ->forTeam($this->team)
            ->confirmed()
            ->create([
                'start_at' => $start,
                'end_at' => Date::parse($start)->addHours(2),
                'group_name' => null,
                ...$attributes,
            ]);

        if ($status instanceof BookingAttendeeStatus) {
            $booking->attendees()->attach($this->member->id, ['status' => $status->value]);
        }

        return $booking;
    }

    /**
     * @return TestResponse<Response>
     */
    private function home(): TestResponse
    {
        return $this->get(route('mobile.home'))->assertOk();
    }

    public function test_home_is_all_caught_up_with_teams_that_open_on_the_full_site(): void
    {
        $this->home()
            ->assertSeeHtml('data-mobile-home-section="caught-up"')
            ->assertSeeHtml('data-mobile-home-section="teams"')
            ->assertSeeHtml(MobileUrl::fullSite(TeamsDashboard::getUrl(panel: 'teams', tenant: $this->team)))
            ->assertDontSeeHtml('data-mobile-dev-notice')
            ->assertDontSeeHtml('data-mobile-home-section="this-week"');
    }

    public function test_my_teams_lists_only_memberships_for_a_system_admin(): void
    {
        $otherTeam = Team::factory()->create();
        $this->member->forceFill(['is_system_admin' => true])->save();

        $this->home()
            ->assertSeeHtml(MobileUrl::fullSite(TeamsDashboard::getUrl(panel: 'teams', tenant: $this->team)))
            ->assertDontSeeHtml(MobileUrl::fullSite(TeamsDashboard::getUrl(panel: 'teams', tenant: $otherTeam)));
    }

    public function test_this_week_and_needs_response_rows_open_the_mobile_booking(): void
    {
        $soon = $this->booking('2026-11-04 18:00:00', BookingAttendeeStatus::Accepted, ['activity_label' => 'Tomorrow session']);
        $invite = $this->booking('2026-12-10 18:00:00', BookingAttendeeStatus::NeedsAction, ['activity_label' => 'December invite']);

        $this->home()
            ->assertSeeHtml('data-mobile-home-section="this-week"')
            ->assertSeeHtml('data-mobile-home-section="needs-response"')
            ->assertSee('Tomorrow session')
            ->assertSee('December invite')
            ->assertSeeHtml(route('mobile.booking', $soon))
            ->assertSeeHtml(route('mobile.booking', $invite))
            ->assertDontSeeHtml('data-mobile-home-section="caught-up"');
    }

    public function test_debriefs_due_open_the_mobile_debrief(): void
    {
        $this->team->enableFeature(TeamFeature::Debrief, now()->subMonths(2));
        $this->team->save();

        $booking = $this->booking('2026-11-03 08:00:00', BookingAttendeeStatus::Accepted, [
            'lead_instructor_id' => $this->member->id,
            'activity_label' => 'Debrief session',
        ]);

        $this->home()
            ->assertSeeHtml('data-mobile-home-section="debriefs"')
            ->assertSeeHtml(route('mobile.booking.debrief', $booking))
            ->assertSeeHtml('data-mobile-nav="push"')
            ->assertSeeHtml('d="m8.25 4.5 7.5 7.5-7.5 7.5"')
            ->assertDontSeeHtml(MobileUrl::fullSite(MobileUrl::filamentBooking($booking)))
            ->assertDontSeeHtml('data-mobile-home-section="this-week"');
    }

    public function test_next_led_booking_shows_the_lead_warning(): void
    {
        $this->booking('2026-12-10 09:00:00', null, ['lead_instructor_id' => $this->member->id]);

        $this->home()
            ->assertSeeHtml('data-mobile-home-section="next-led"')
            ->assertSee('You are the lead instructor.');
    }

    public function test_tasks_open_the_mobile_task(): void
    {
        $this->team->forceFill(['features' => [TeamFeature::Tasks->value => true]])->save();
        $task = Task::factory()->forTeam($this->team)->create([
            'summary' => 'Overdue pad check',
            'due_at' => now()->subDay(),
        ]);
        TaskAttendance::query()->create([
            'task_id' => $task->id,
            'user_id' => $this->member->id,
            'status' => TaskAttendeeStatus::Accepted,
        ]);
        $invite = Task::factory()->forTeam($this->team)->create([
            'summary' => 'Invite to restock',
            'due_at' => now()->addDays(2),
        ]);
        TaskAttendance::query()->create([
            'task_id' => $invite->id,
            'user_id' => $this->member->id,
            'status' => TaskAttendeeStatus::NeedsAction,
        ]);

        $this->home()
            ->assertSeeInOrder([__('Overdue'), 'Overdue pad check', __('Needs your response'), 'Invite to restock'])
            ->assertSeeHtml('data-mobile-home-section="overdue"')
            ->assertSeeHtml('data-mobile-home-section="needs-response"')
            ->assertSee('Overdue pad check')
            ->assertDontSeeHtml('data-mobile-home-section="tasks"')
            ->assertSeeHtml('href="'.route('mobile.task', $task).'"')
            ->assertDontSeeHtml(MobileUrl::fullSite(TaskResource::viewUrl($task)));
    }

    public function test_latest_news_opens_the_post_on_mobile(): void
    {
        $post = NewsPost::factory()->forTeam($this->team)->published()->create([
            'title' => 'Wall reopens',
            'published_at' => now()->subDay(),
        ]);

        $this->home()
            ->assertSeeHtml('data-mobile-home-section="news"')
            ->assertSee('Wall reopens')
            ->assertSeeHtml('href="'.route('mobile.news.show', [$this->team, $post]).'"')
            ->assertSeeHtml('href="'.route('mobile.news').'"');
    }

    public function test_unread_inbox_alone_points_to_the_inbox_instead_of_caught_up(): void
    {
        $booking = $this->booking('2026-12-10 09:00:00', null);
        $this->member->notify(new LeadNeededNotification($booking, null));

        $this->home()
            ->assertSeeHtml('data-mobile-home-section="inbox"')
            ->assertSeeHtml(route('mobile.inbox'))
            ->assertDontSeeHtml('data-mobile-home-section="caught-up"');
    }

    public function test_full_site_exit_sets_sticky_and_opens_the_requested_page(): void
    {
        $this->get(route('mobile.full-site', ['to' => '/member/bookings?tab=invites']))
            ->assertRedirect('/member/bookings?tab=invites');

        $this->assertTrue(StickyFullSite::enabled());
    }

    #[DataProvider('externalTargets')]
    public function test_full_site_exit_ignores_external_targets(string $target): void
    {
        $this->get(route('mobile.full-site', ['to' => $target]))
            ->assertRedirect(Dashboard::getUrl(panel: 'member'));
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function externalTargets(): \Iterator
    {
        yield 'other host' => ['https://evil.example/member'];
        yield 'protocol relative' => ['//evil.example/member'];
        yield 'backslash' => ['/\\evil.example'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'relative path' => ['member/bookings'];
    }
}
