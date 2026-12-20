<?php

namespace App\Support\Mobile;

use App\Enums\MembershipRole;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Filament\Member\Resources\NewsPosts\NewsPostResource;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboard;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\Avatars;
use App\Support\DebriefCatchUp;
use App\Support\LeadAttendanceWarning;
use App\Support\MemberDashboard;
use Illuminate\Support\Collection;

/**
 * View payload for `/m` Home: the member dashboard sections, in the Filament order.
 * Bookings open on `/m`; tasks, debriefs, news and teams leave for the full site.
 */
final readonly class MobileHomePresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return array<string, mixed>
     */
    public function sections(): array
    {
        $dashboard = app(MemberDashboard::class, ['user' => $this->viewer]);

        $debriefs = app(DebriefCatchUp::class)->outstandingLedBy($this->viewer)->values();
        $thisWeek = $dashboard->thisWeek();
        $needs = $dashboard->needsResponse();
        $assigned = $dashboard->assignedTasks();
        $nextLed = $dashboard->nextLedDay();
        $teams = $this->teams();
        $nothingShown = $debriefs->isEmpty()
            && $thisWeek['rows']->isEmpty()
            && $needs['awaiting']->isEmpty()
            && $needs['maybe']->isEmpty()
            && $needs['tasks']->isEmpty()
            && $assigned['overdue']->isEmpty()
            && $assigned['assigned']->isEmpty()
            && $nextLed->isEmpty();

        // Only re-ask the dashboard (for unread inbox) when no section has anything to show.
        $caughtUp = $nothingShown && ! $dashboard->hasAttention();

        return [
            'debriefs' => [
                'rows' => $debriefs->take(MemberDashboard::PREVIEW_LIMIT)->values(),
                'total' => $debriefs->count(),
            ],
            'this_week' => [
                ...$thisWeek,
                'see_all_url' => MobileUrl::bookings(),
            ],
            'needs_response' => [
                ...$needs,
                'tasks' => $this->taskRows($needs['tasks']),
                'invites_url' => MobileUrl::fullSite(BookingResource::getUrl('index', ['tab' => 'invites'], panel: 'member')),
                'tasks_url' => MobileUrl::fullSite(TaskResource::getUrl('index', panel: 'member')),
            ],
            'assigned_tasks' => [
                'overdue' => $this->taskRows($assigned['overdue']),
                'overdue_total' => $assigned['overdueTotal'],
                'assigned' => $this->taskRows($assigned['assigned']),
                'assigned_total' => $assigned['assignedTotal'],
                'tasks_url' => MobileUrl::fullSite(TaskResource::getUrl('index', panel: 'member')),
            ],
            'next_led' => [
                'rows' => $nextLed,
                'warnings' => $nextLed->mapWithKeys(fn (Booking $booking): array => [
                    $booking->getKey() => $booking->attendees->first()?->attendance?->isAccepted()
                        ? null
                        : LeadAttendanceWarning::message($booking),
                ])->all(),
            ],
            'caught_up' => $caughtUp,
            // Unread inbox is the only thing left: point there rather than show an empty Home.
            'inbox_prompt' => $nothingShown && ! $caughtUp,
            'teams' => $teams,
            'news' => $this->news($dashboard),
        ];
    }

    public function debriefUrl(Booking $booking): string
    {
        return MobileUrl::fullSite(MobileUrl::filamentBooking($booking));
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array{summary: string, due_label: ?string, overdue: bool, venue_name: ?string, team_name: ?string, team_color: mixed, url: string}>
     */
    private function taskRows(Collection $tasks): array
    {
        $timezone = $this->viewer->timezoneName();

        return $tasks->map(fn (Task $task): array => [
            'summary' => (string) $task->summary,
            'due_label' => $task->due_at !== null
                ? localDate($task->due_at, $timezone)->isoFormat('ddd D MMM HH:mm')
                : null,
            'overdue' => $task->isOverdue(),
            'venue_name' => $task->venue?->name,
            'team_name' => $task->team?->name,
            'team_color' => $task->team?->brandColor()->getColor(),
            'url' => MobileUrl::fullSite(TaskResource::viewUrl($task)),
        ])->values()->all();
    }

    /**
     * @return list<array{name: string, avatar_url: string, role: ?MembershipRole, url: string}>
     */
    private function teams(): array
    {
        return $this->viewer->teams()->orderBy('name')->get()
            ->map(fn (Team $team): array => [
                'name' => $team->name,
                'avatar_url' => Avatars::teamUrl($team, 40),
                'role' => $this->viewer->roleOn($team),
                'url' => MobileUrl::fullSite(TeamsDashboard::getUrl(panel: 'teams', tenant: $team)),
            ])
            ->values()
            ->all();
    }

    /**
     * @return ?array{title: string, excerpt: string, url: string, all_url: string, is_new: bool, team_name: ?string, team_color: mixed, byline: string}
     */
    private function news(MemberDashboard $dashboard): ?array
    {
        $post = $dashboard->latestNews();

        if (! $post instanceof NewsPost) {
            return null;
        }

        $publishedAt = $post->published_at?->timezone($this->viewer->timezoneName());

        return [
            'title' => (string) $post->title,
            'excerpt' => (string) $post->excerpt(),
            'url' => MobileUrl::fullSite($post->memberUrl()),
            'all_url' => MobileUrl::fullSite(NewsPostResource::getUrl('index', panel: 'member')),
            'is_new' => $dashboard->newsIsUnread($post),
            'team_name' => $post->team?->name,
            'team_color' => $post->team?->brandColor()->getColor(),
            'byline' => implode(' · ', array_filter([
                $post->author?->name ? __('By :author', ['author' => $post->author->name]) : null,
                $publishedAt ? __('Posted :when', ['when' => $publishedAt->diffForHumans()]) : null,
            ])),
        ];
    }
}
