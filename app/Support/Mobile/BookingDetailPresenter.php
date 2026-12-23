<?php

namespace App\Support\Mobile;

use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Enums\TeamFeature;
use App\Models\Booking;
use App\Models\EquipmentSet;
use App\Models\User;
use App\Support\BookingGuestList;
use App\Support\BookingWhen;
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
            'notes_html' => filled($booking->notes)
                ? MobileUrl::rewriteHtml(Str::markdown((string) $booking->notes, [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]))
                : null,
            'lead_instructor_name' => $booking->leadInstructor?->name,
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
            'debrief' => $this->debrief($booking),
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
     * Whether the person appears on the guest list this viewer sees (same filter as guestList()).
     */
    public function guestListIncludes(Booking $booking, User $person): bool
    {
        if (! $this->canSeeGuestList($booking)) {
            return false;
        }

        $booking->loadMissing(['team', 'attendees']);
        $attendee = $booking->attendees->find($person->getKey());

        if (! $attendee instanceof User) {
            return false;
        }

        $isManager = $booking->team !== null && $this->viewer->manages($booking->team);

        if ($isManager) {
            return true;
        }

        if ($attendee->isSuspended()) {
            return false;
        }

        return $booking->isLead($this->viewer)
            || $attendee->is($this->viewer)
            || in_array(
                $attendee->attendance?->status,
                [BookingAttendeeStatus::Accepted, BookingAttendeeStatus::Tentative],
                true,
            );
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
        $booking->loadMissing(['team', 'attendees']);

        $isLead = $booking->isLead($this->viewer);
        $isManager = $booking->team !== null && $this->viewer->manages($booking->team);
        $visibleStatuses = $isLead || $isManager
            ? BookingAttendeeStatus::cases()
            : [BookingAttendeeStatus::Accepted, BookingAttendeeStatus::Tentative];
        $attendees = $booking->attendees;

        if (! $isLead && ! $isManager) {
            $attendees = $attendees->filter(
                fn (User $attendee): bool => in_array(
                    $attendee->attendance?->status,
                    [BookingAttendeeStatus::Accepted, BookingAttendeeStatus::Tentative],
                    true,
                ) || $attendee->is($this->viewer),
            );
            $visibleStatuses = BookingAttendeeStatus::cases();
        }

        $roster = BookingGuestList::forBooking(
            $booking,
            $attendees,
            $visibleStatuses,
            includeSuspended: $isManager,
            includeAccessDetails: $isLead,
        );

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
            'show_qualified' => $isLead && $roster['show_qualified'],
            'show_keys' => $isLead && $roster['show_keys'],
        ];
    }
}
