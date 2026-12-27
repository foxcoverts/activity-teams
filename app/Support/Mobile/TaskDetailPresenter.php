<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskStatus;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Models\Booking;
use App\Models\Task;
use App\Models\User;
use App\Support\Avatars;
use App\Support\Palette;
use App\Support\TaskCalendarEligibility;
use App\Support\TaskRelatedBookingList;
use Illuminate\Support\Str;

/**
 * JSON + view payload for `/m/tasks/{id}` and `/m/data/tasks/{id}`.
 * This is the snapshot contract for the offline warmer.
 */
final readonly class TaskDetailPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return array<string, mixed>
     */
    public function one(Task $task): array
    {
        $task->loadMissing(['team', 'venue', 'attendance.user']);

        $location = $task->location;
        $addressLines = $location !== null
            ? array_values($location->addressArray())
            : [];
        $timezone = $this->viewer->timezoneName();
        $status = $task->status ?? TaskStatus::NeedsAction;
        $priority = $task->priority;
        $own = $task->isAssignedTo($this->viewer) ? $task->attendance?->status : null;
        $assignee = $task->assignee();
        $canRespond = $this->viewer->can('respondAsAssignee', $task) && ! $task->isCancelled();
        $canComplete = $this->viewer->can('complete', $task);

        return [
            'id' => (string) $task->getKey(),
            'url' => route('mobile.task', $task),
            'data_url' => route('mobile.data.task', $task),
            'summary' => (string) $task->summary,
            'notes_html' => filled($task->description)
                ? MobileUrl::rewriteHtml(Str::markdown((string) $task->description, [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]))
                : null,
            'status' => $status->value,
            'status_label' => $status->getLabel(),
            'status_color' => $status->getColor(),
            'status_icon' => $status->getIcon(),
            'status_tone' => ChipTone::vars($task->isOverdue() ? Palette::destructive() : $status->getColor()),
            'priority' => $priority->value,
            'priority_label' => $priority->getLabel(),
            'priority_color' => $priority->getColor(),
            'priority_icon' => $priority->getIcon(),
            'priority_tone' => ChipTone::vars($priority->getColor()),
            'overdue' => $task->isOverdue(),
            'due_label' => $task->due_at !== null
                ? localDate($task->due_at, $timezone)->isoFormat('ddd D MMM YYYY, HH:mm')
                : null,
            'started_label' => $task->started_at !== null
                ? localDate($task->started_at, $timezone)->isoFormat('ddd D MMM YYYY, HH:mm')
                : null,
            'completed_label' => $task->completed_at !== null
                ? localDate($task->completed_at, $timezone)->isoFormat('ddd D MMM YYYY, HH:mm')
                : null,
            'location_name' => $location !== null ? $location->name : $task->venue?->name,
            'address_lines' => $addressLines,
            'directions' => Directions::to($location, $task->coords),
            'team_name' => $task->team?->name,
            'team_color' => $task->team?->brandColor()->getColor(),
            'team_chip' => $task->team !== null
                ? ChipTone::vars($task->team->brandColor()->getColor())
                : null,
            'assignee_name' => $assignee?->name,
            'assignee_avatar_url' => $assignee instanceof User ? Avatars::userUrl($assignee, 64) : null,
            'own_response' => $own?->value,
            'own_response_label' => $own?->getLabel(),
            'own_response_color' => $own?->getColor(),
            'own_response_icon' => $own?->getIcon(),
            'own_response_tone' => $own !== null ? ChipTone::vars($own->getColor()) : null,
            'own_response_sentence' => $own?->responseSentence(),
            'can_respond' => $canRespond,
            'responses' => $canRespond ? $this->responses($own) : [],
            'can_complete' => $canComplete,
            'can_start' => $canComplete && $status === TaskStatus::NeedsAction,
            'can_mark_complete' => $canComplete && ! $task->isComplete() && ! $task->isCancelled(),
            'can_reopen' => $canComplete && ($task->isComplete() || $task->isCancelled()),
            'complete_url' => route('mobile.task.complete', $task),
            'start_url' => route('mobile.task.start', $task),
            'respond_url' => route('mobile.task.respond', $task),
            'share' => $this->share($task),
            'comments' => (new CommentThreadPresenter($this->viewer))->for(
                $task,
                route('mobile.task', $task),
                route('mobile.task.comments.store', $task),
            ),
            'related_bookings' => $this->relatedBookings($task),
            'filament_url' => TaskResource::viewUrl($task),
            'can_warm' => $this->viewer->can('view', $task),
        ];
    }

    /**
     * @return ?array{
     *     summary: string,
     *     hidden_past_count: int,
     *     items: list<array{id: string, label: string, url: string, past: bool}>
     * }
     */
    private function relatedBookings(Task $task): ?array
    {
        $attached = TaskRelatedBookingList::visibleFor($task, $this->viewer);

        if ($attached->isEmpty()) {
            return null;
        }

        $upcoming = $attached->filter(fn (Booking $booking): bool => TaskRelatedBookingList::upcoming($booking));

        return [
            'summary' => __('Related bookings (:count)', ['count' => $upcoming->count()]),
            'hidden_past_count' => $attached->count() - $upcoming->count(),
            'items' => $attached->map(fn (Booking $booking): array => [
                'id' => (string) $booking->getKey(),
                'label' => $booking->relatedLabel(),
                'url' => route('mobile.booking', $booking),
                'past' => ! TaskRelatedBookingList::upcoming($booking),
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function responses(?TaskAttendeeStatus $own): array
    {
        return collect([
            TaskAttendeeStatus::Accepted,
            TaskAttendeeStatus::Tentative,
            TaskAttendeeStatus::Declined,
        ])
            ->reject(fn (TaskAttendeeStatus $status): bool => $own === $status)
            ->map(fn (TaskAttendeeStatus $status): array => [
                'value' => $status->value,
                'label' => match ($status) {
                    TaskAttendeeStatus::Accepted => __('Accept'),
                    TaskAttendeeStatus::Tentative => __('Maybe'),
                    TaskAttendeeStatus::Declined => __('Decline'),
                },
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{title: string, url: string, calendar_url: ?string, email_invite_url: ?string}
     */
    private function share(Task $task): array
    {
        $calendar = TaskCalendarEligibility::allows($task, $this->viewer);

        return [
            'title' => (string) $task->summary,
            'url' => TaskResource::viewUrl($task),
            'calendar_url' => $calendar ? route('task.show.ics', $task) : null,
            'email_invite_url' => $calendar ? route('mobile.task.email-invite', $task) : null,
        ];
    }
}
