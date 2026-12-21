<?php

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
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class MobileHomeTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-03 12:00:00');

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
                'end_at' => Carbon::parse($start)->addHours(2),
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
            ->assertSee('data-mobile-home-section="caught-up"', false)
            ->assertSee('data-mobile-home-section="teams"', false)
            ->assertSee(MobileUrl::fullSite(TeamsDashboard::getUrl(panel: 'teams', tenant: $this->team)), false)
            ->assertDontSee('data-mobile-dev-notice', false)
            ->assertDontSee('data-mobile-home-section="this-week"', false);
    }

    public function test_my_teams_lists_only_memberships_for_a_system_admin(): void
    {
        $otherTeam = Team::factory()->create();
        $this->member->forceFill(['is_system_admin' => true])->save();

        $this->home()
            ->assertSee(MobileUrl::fullSite(TeamsDashboard::getUrl(panel: 'teams', tenant: $this->team)), false)
            ->assertDontSee(MobileUrl::fullSite(TeamsDashboard::getUrl(panel: 'teams', tenant: $otherTeam)), false);
    }

    public function test_this_week_and_needs_response_rows_open_the_mobile_booking(): void
    {
        $soon = $this->booking('2026-11-04 18:00:00', BookingAttendeeStatus::Accepted, ['activity_label' => 'Tomorrow session']);
        $invite = $this->booking('2026-12-10 18:00:00', BookingAttendeeStatus::NeedsAction, ['activity_label' => 'December invite']);

        $this->home()
            ->assertSee('data-mobile-home-section="this-week"', false)
            ->assertSee('data-mobile-home-section="needs-response"', false)
            ->assertSee('Tomorrow session')
            ->assertSee('December invite')
            ->assertSee(route('mobile.booking', $soon), false)
            ->assertSee(route('mobile.booking', $invite), false)
            ->assertDontSee('data-mobile-home-section="caught-up"', false);
    }

    public function test_debriefs_due_leave_for_the_full_site_booking(): void
    {
        $this->team->enableFeature(TeamFeature::Debrief, now()->subMonths(2));
        $this->team->save();

        $booking = $this->booking('2026-11-03 08:00:00', BookingAttendeeStatus::Accepted, [
            'lead_instructor_id' => $this->member->id,
            'activity_label' => 'Debrief session',
        ]);

        $this->home()
            ->assertSee('data-mobile-home-section="debriefs"', false)
            ->assertSee(MobileUrl::fullSite(MobileUrl::filamentBooking($booking)), false)
            ->assertDontSee('data-mobile-home-section="this-week"', false);
    }

    public function test_next_led_booking_shows_the_lead_warning(): void
    {
        $this->booking('2026-12-10 09:00:00', null, ['lead_instructor_id' => $this->member->id]);

        $this->home()
            ->assertSee('data-mobile-home-section="next-led"', false)
            ->assertSee('You are the lead instructor.');
    }

    public function test_tasks_leave_for_the_full_site_task(): void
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

        $this->home()
            ->assertSee('data-mobile-home-section="tasks"', false)
            ->assertSee('Overdue pad check')
            ->assertSee(MobileUrl::fullSite(TaskResource::viewUrl($task)), false);
    }

    public function test_latest_news_leaves_for_the_full_site_post(): void
    {
        $post = NewsPost::factory()->forTeam($this->team)->published()->create([
            'title' => 'Wall reopens',
            'published_at' => now()->subDay(),
        ]);

        $this->home()
            ->assertSee('data-mobile-home-section="news"', false)
            ->assertSee('Wall reopens')
            ->assertSee(MobileUrl::fullSite($post->memberUrl()), false);
    }

    public function test_unread_inbox_alone_points_to_the_inbox_instead_of_caught_up(): void
    {
        $booking = $this->booking('2026-12-10 09:00:00', null);
        $this->member->notify(new LeadNeededNotification($booking, null));

        $this->home()
            ->assertSee('data-mobile-home-section="inbox"', false)
            ->assertSee(route('mobile.inbox'), false)
            ->assertDontSee('data-mobile-home-section="caught-up"', false);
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
     * @return array<string, array{string}>
     */
    public static function externalTargets(): array
    {
        return [
            'other host' => ['https://evil.example/member'],
            'protocol relative' => ['//evil.example/member'],
            'backslash' => ['/\\evil.example'],
            'javascript' => ['javascript:alert(1)'],
            'relative path' => ['member/bookings'],
        ];
    }
}
