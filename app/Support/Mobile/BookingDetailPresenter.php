<?php

namespace App\Support\Mobile;

use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Enums\TeamFeature;
use App\Models\Booking;
use App\Models\EquipmentSet;
use App\Models\Task;
use App\Models\User;
use App\Services\OpenMeteoWeatherService;
use App\Support\Avatars;
use App\Support\BookingCalendarEligibility;
use App\Support\BookingGuestList;
use App\Support\BookingPeople;
use App\Support\BookingTaskList;
use App\Support\BookingWhen;
use App\Support\Palette;
use App\Support\RelatedBookingList;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * JSON + view payload for `/m/bookings/{id}` and `/m/data/bookings/{id}`.
 */
final class BookingDetailPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return array<string, mixed>
     */
    public function one(Booking $booking): array
    {
        $booking->loadMissing([
            'activity',
            'audience',
            'team',
            'venue',
            'attendees',
            'leadInstructor',
            'debrief.equipmentSets',
            'debrief.completedBy',
        ]);

        $base = (new BookingAgendaPresenter($this->viewer))->one($booking);
        $canSeeGuestList = $this->canSeeGuestList($booking);
        $canSeeLeadNotes = $this->canSeeLeadNotes($booking);

        $location = $booking->location;
        $addressLines = $location !== null
            ? array_values($location->addressArray())
            : [];

        return [
            ...$base,
            'when_label' => BookingWhen::format($booking),
            'audience_name' => $booking->audience?->name,
            'group_name' => filled($booking->group_name) ? (string) $booking->group_name : null,
            'location_name' => $location->name ?? $booking->venue?->name,
            'address_lines' => $addressLines,
            'directions' => Directions::to($location, $booking->coords),
            'notes_html' => filled($booking->notes)
                ? MobileUrl::rewriteHtml(Str::markdown((string) $booking->notes, [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]))
                : null,
            'lead_instructor_name' => $booking->leadInstructor?->name,
            'lead_instructor_avatar_url' => $booking->leadInstructor instanceof User
                ? Avatars::userUrl($booking->leadInstructor, 64)
                : null,
            'lead_instructor_notes_html' => $canSeeLeadNotes && filled($booking->lead_instructor_notes)
                ? MobileUrl::rewriteHtml(Str::markdown((string) $booking->lead_instructor_notes, [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]))
                : null,
            'status_tone' => ChipTone::vars($booking->status->getColor()),
            'can_see_guest_list' => $canSeeGuestList,
            'guest_list' => $canSeeGuestList ? $this->guestList($booking) : null,
            'is_past' => $booking->isPast(),
            'can_respond' => $this->canRespond($booking),
            'responses' => $this->responses($booking),
            'own_response' => $this->ownResponse($booking),
            'keys_today' => $this->keysToday($booking),
            'debrief' => $this->debrief($booking),
            'share' => $this->share($booking),
            'comments' => (new CommentThreadPresenter($this->viewer))->for(
                $booking,
                route('mobile.booking', $booking),
                route('mobile.booking.comments.store', $booking),
            ),
            'tasks' => $this->tasks($booking),
            'related_bookings' => $this->relatedBookings($booking),
            'weather' => (new BookingWeatherPresenter(resolve(OpenMeteoWeatherService::class)))->for($booking),
            'timeline' => (new BookingTimelinePresenter($this->viewer))->for($booking),
        ];
    }

    /**
     * @return ?array{
     *     summary: string,
     *     open: bool,
     *     items: list<array{
     *         id: string,
     *         summary: string,
     *         overdue: bool,
     *         overdue_tone: ?array<string, string>,
     *         priority: int,
     *         priority_label: string,
     *         priority_icon: Heroicon,
     *         priority_color: array<int, string>,
     *         priority_tone: ?array<string, string>,
     *         assignee_name: ?string,
     *         assignee_avatar_url: ?string,
     *         assigned_to_viewer: bool,
     *         can_complete: bool,
     *         complete_url: string,
     *         url: string,
     *         data_url: string,
     *         can_warm: bool
     *     }>
     * }
     */
    private function tasks(Booking $booking): ?array
    {
        $tasks = BookingTaskList::visibleFor($booking, $this->viewer);

        if ($tasks->isEmpty()) {
            return null;
        }

        $overdue = $tasks->filter(fn (Task $task): bool => $task->isOverdue())->count();
        $open = $tasks->contains(
            fn (Task $task): bool => $task->isOverdue() && $task->isAssignedTo($this->viewer),
        );

        $summary = $overdue > 0
            ? __('Tasks (:count), :overdue overdue', [
                'count' => $tasks->count(),
                'overdue' => $overdue,
            ])
            : __('Tasks (:count)', ['count' => $tasks->count()]);

        return [
            'summary' => $summary,
            'open' => $open,
            'items' => $tasks->map(function (Task $task) use ($booking): array {
                $assignee = $task->assignee();

                return [
                    'id' => (string) $task->getKey(),
                    'summary' => (string) $task->summary,
                    'overdue' => $task->isOverdue(),
                    'overdue_tone' => $task->isOverdue() ? ChipTone::vars(Palette::destructive()) : null,
                    'priority' => $task->priority->value,
                    'priority_label' => $task->priority->getLabel(),
                    'priority_icon' => $task->priority->getIcon(),
                    'priority_color' => $task->priority->getColor(),
                    'priority_tone' => ChipTone::vars($task->priority->getColor()),
                    'assignee_name' => $assignee?->name,
                    'assignee_avatar_url' => $assignee instanceof User ? Avatars::userUrl($assignee, 64) : null,
                    'assigned_to_viewer' => $task->isAssignedTo($this->viewer),
                    'can_complete' => $this->viewer->can('complete', $task),
                    'complete_url' => route('mobile.task.complete', $task),
                    'url' => route('mobile.task', ['task' => $task, 'from' => $booking->getKey()]),
                    'data_url' => route('mobile.data.task', $task),
                    'can_warm' => $this->viewer->can('view', $task),
                ];
            })->values()->all(),
        ];
    }

    /**
     * @return ?array{summary: string, items: list<array{id: string, label: string, url: string}>}
     */
    private function relatedBookings(Booking $booking): ?array
    {
        $related = RelatedBookingList::visibleFor($booking, $this->viewer);

        if ($related->isEmpty()) {
            return null;
        }

        return [
            'summary' => __('Related bookings (:count)', ['count' => $related->count()]),
            'items' => $related->map(fn (Booking $related): array => [
                'id' => (string) $related->getKey(),
                'label' => $related->relatedLabel(),
                'url' => route('mobile.booking', $related),
            ])->values()->all(),
        ];
    }

    /**
     * Who attending has the keys today, for the lead or a team manager.
     *
     * @return ?array{
     *     summary: string,
     *     missing: bool,
     *     count: int,
     *     people: list<array{
     *         id: string,
     *         name: string,
     *         avatar_url: string,
     *         url: ?string,
     *         can_open: bool,
     *         can_warm: bool,
     *         status: string,
     *         status_label: string,
     *         keys_label: string
     *     }>
     * }
     */
    private function keysToday(Booking $booking): ?array
    {
        if (! BookingPeople::viewerMaySeeBookingKeys($booking, $this->viewer)) {
            return null;
        }

        $people = array_map(function (array $holder) use ($booking): array {
            $subject = $booking->attendees->find($holder['id']);
            $url = null;
            $canOpen = false;
            $canWarm = false;
            $status = BookingAttendeeStatus::Accepted;

            if ($subject instanceof User) {
                $access = new BookingPersonAccess($this->viewer, $booking, $subject);
                $canOpen = $access->mayOpen();
                $canWarm = $access->mayWarm();
                $url = $canOpen || $canWarm
                    ? route('mobile.booking.person', [$booking, $subject])
                    : null;

                if ($subject->attendance?->status instanceof BookingAttendeeStatus) {
                    $status = $subject->attendance->status;
                }
            }

            return [
                'id' => $holder['id'],
                'name' => $holder['name'],
                'avatar_url' => $holder['avatar_url'],
                'url' => $url,
                'can_open' => $canOpen,
                'can_warm' => $canWarm,
                'status' => $status->value,
                'status_label' => $status->getLabel(),
                'keys_label' => collect($holder['rings'])->pluck('name')->join(', '),
            ];
        }, BookingPeople::attendingKeyHolders($booking));

        $missing = $people === [];

        return [
            'summary' => $missing
                ? __('No key holder attending')
                : __('Key holders attending: :names', [
                    'names' => collect($people)->pluck('name')->join(', '),
                ]),
            'missing' => $missing,
            'count' => count($people),
            'people' => $people,
        ];
    }

    /**
     * The header Share sheet. The link is the canonical full-site URL, which phones open in `/m`;
     * the calendar items only for someone who may add the booking to their calendar.
     *
     * @return array{title: string, url: string, calendar_url: ?string, email_invite_url: ?string}
     */
    private function share(Booking $booking): array
    {
        $calendar = BookingCalendarEligibility::allows($booking, $this->viewer);

        return [
            'title' => $booking->activityTitle(),
            'url' => MobileUrl::filamentBooking($booking),
            'calendar_url' => $calendar ? route('booking.show.ics', $booking) : null,
            'email_invite_url' => $calendar ? route('mobile.booking.email-invite', $booking) : null,
        ];
    }

    /**
     * Completed debrief, under the same gate as the Filament booking view.
     *
     * @return ?array{
     *     summary: string,
     *     hours: string,
     *     participant_count: int,
     *     weather_label: ?string,
     *     notes: ?string,
     *     equipment: list<string>,
     *     completed_at_label: string,
     *     completed_by_name: ?string,
     *     completed_by_avatar_url: ?string,
     *     completed_by_role: ?string
     * }
     */
    private function debrief(Booking $booking): ?array
    {
        $debrief = $booking->debrief;

        if ($debrief === null || $booking->team === null || ! $booking->team->featureEnabled(TeamFeature::Debrief)) {
            return null;
        }

        $completedAt = localDate($debrief->completed_at, $booking->timezone);
        $completedBy = $debrief->completedBy?->name;

        return [
            'summary' => $completedBy !== null
                ? __('Debrief: completed by :name, :date', ['name' => $completedBy, 'date' => $completedAt->format('j M Y')])
                : __('Debrief: completed :date', ['date' => $completedAt->format('j M Y')]),
            'hours' => (string) $debrief->hours,
            'participant_count' => $debrief->participant_count,
            'weather_label' => $debrief->weather?->getLabel(),
            'notes' => filled($debrief->notes) ? (string) $debrief->notes : null,
            'equipment' => $debrief->equipmentSets->map(fn (EquipmentSet $set): string => (string) $set->name)->values()->all(),
            'completed_at_label' => $completedAt->format('j M Y, H:i'),
            'completed_by_name' => $completedBy,
            'completed_by_avatar_url' => $debrief->completedBy instanceof User
                ? Avatars::userUrl($debrief->completedBy, 64)
                : null,
            'completed_by_role' => $debrief->completedByRoleLabel(),
        ];
    }

    /**
     * @return ?array{status: string, sentence: string}
     */
    private function ownResponse(Booking $booking): ?array
    {
        $own = $booking->attendees
            ->firstWhere('id', $this->viewer->getKey())
            ?->attendance
            ?->status;

        if (! $own instanceof BookingAttendeeStatus || $own === BookingAttendeeStatus::NeedsAction) {
            return null;
        }

        return [
            'status' => $own->value,
            'sentence' => $own->responseSentence(),
        ];
    }

    public function canRespond(Booking $booking): bool
    {
        return $booking->acceptsInvites()
            && $this->viewer->can('respond', [$booking, $this->viewer])
            && $this->responses($booking) !== [];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function responses(Booking $booking): array
    {
        $own = $booking->attendees
            ->firstWhere('id', $this->viewer->getKey())
            ?->attendance
            ?->status;

        $current = BookingAttendeeResponse::tryFromStatus($own);

        return array_values(array_map(
            fn (BookingAttendeeResponse $response): array => [
                'value' => $response->value,
                'label' => $response->getLabel(),
            ],
            array_filter(
                BookingAttendeeResponse::cases(),
                fn (BookingAttendeeResponse $response): bool => $response !== $current,
            ),
        ));
    }

    public function canSeeGuestList(Booking $booking): bool
    {
        $booking->loadMissing('team');

        if ($booking->team === null) {
            return false;
        }

        return $this->viewer->isCurrentMemberOf($booking->team)
            || $this->viewer->can('update', $booking);
    }

    /**
     * Whether the person appears on the guest list this viewer sees.
     */
    public function guestListIncludes(Booking $booking, User $person): bool
    {
        return $this->canSeeGuestList($booking)
            && BookingGuestList::row(BookingGuestList::forViewer($booking, $this->viewer), $person) !== null;
    }

    public function canSeeLeadNotes(Booking $booking): bool
    {
        $booking->loadMissing('team');

        return $booking->requires_lead_instructor
            && filled($booking->lead_instructor_notes)
            && $booking->team !== null
            && ($booking->isLead($this->viewer) || $this->viewer->manages($booking->team));
    }

    /**
     * @return array{
     *     groups: list<array{key: string, label: string, open: bool, people: list<array{id: string, name: string, avatar_url: string, status: string, status_label: string, guest: bool, under_18: bool, is_parent: bool, qualified: bool, key_badge: ?string, key_badge_label: ?string}>}>,
     *     show_qualified: bool,
     *     show_keys: bool
     * }
     */
    private function guestList(Booking $booking): array
    {
        $roster = BookingGuestList::forViewer($booking, $this->viewer);

        $groups = array_map(function (array $group) use ($booking): array {
            $group['people'] = array_map(function (array $person) use ($booking): array {
                $status = $person['status'];
                $subject = $booking->attendees->find($person['id']);
                $url = null;
                $canOpen = false;
                $canWarm = false;

                if ($subject instanceof User) {
                    $access = new BookingPersonAccess($this->viewer, $booking, $subject);
                    $canOpen = $access->mayOpen();
                    $canWarm = $access->mayWarm();
                    $url = $canOpen || $canWarm
                        ? route('mobile.booking.person', [$booking, $subject])
                        : null;
                }

                return [
                    'id' => $person['id'],
                    'name' => $person['name'],
                    'avatar_url' => $person['avatar_url'],
                    'status' => $status->value,
                    'status_label' => $status->getLabel(),
                    'guest' => $person['guest'],
                    'under_18' => $person['under_18'],
                    'is_parent' => $person['is_parent'],
                    'qualified' => $person['qualified'],
                    'key_badge' => $person['key_badge'],
                    'key_badge_label' => $person['key_badge'] === 'holder'
                        ? __('Key holder')
                        : null,
                    'can_open' => $canOpen,
                    'url' => $url,
                    'can_warm' => $canWarm,
                    'snapshot_url' => $canWarm
                        ? route('mobile.data.booking.person', [$booking, $subject])
                        : null,
                ];
            }, $group['people']);

            return $group;
        }, $roster['groups']);

        return [
            'groups' => $groups,
            'show_qualified' => $roster['show_qualified'],
            'show_keys' => $roster['show_keys'],
        ];
    }
}
