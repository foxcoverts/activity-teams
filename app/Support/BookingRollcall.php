<?php

namespace App\Support;

use App\Actions\ConfirmAttendanceAction;
use App\Models\Booking;
use App\Models\User;
use App\Support\Mobile\SelectOption;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

final class BookingRollcall
{
    /**
     * @param  array<string, mixed>  $submittedMarks
     * @param  Collection<int, User>|null  $addablePeople
     * @return array{
     *     needs_confirming: list<array{user_id: string, name: string, avatar_url: string, mark: ?string}>,
     *     confirmed: list<array{user_id: string, name: string, avatar_url: string, mark: ?string}>
     * }
     */
    public static function state(
        Booking $booking,
        array $submittedMarks = [],
        ?Collection $addablePeople = null,
    ): array {
        $booking->loadMissing('attendees');

        /** @var list<array{user_id: string, name: string, avatar_url: string, mark: ?string}> $needs */
        $needs = [];
        /** @var list<array{user_id: string, name: string, avatar_url: string, mark: string}> $confirmed */
        $confirmed = [];
        /** @var array<string, true> $included */
        $included = [];

        foreach ($booking->attendees->sortBy(fn (User $attendee): string => $attendee->name) as $attendee) {
            $attendance = $attendee->attendance;

            if ($attendance === null) {
                continue;
            }

            $userId = (string) $attendee->getKey();

            if ($attendance->isAccepted() && $attendance->isAttendanceConfirmed()) {
                $default = ConfirmAttendanceAction::MARK_CONFIRM;
                $target = 'confirmed';
            } elseif ($attendance->isAccepted() || $attendance->isTentative()) {
                $default = null;
                $target = 'needs_confirming';
            } else {
                continue;
            }

            $row = [
                'user_id' => $userId,
                'name' => $attendee->name,
                'avatar_url' => Avatars::userUrl($attendee, 64),
            ];

            if ($target === 'confirmed') {
                $confirmed[] = [
                    ...$row,
                    'mark' => self::validMark($submittedMarks[$userId] ?? null) ?? $default,
                ];
            } else {
                $needs[] = [
                    ...$row,
                    'mark' => self::validMark($submittedMarks[$userId] ?? null) ?? $default,
                ];
            }

            $included[$userId] = true;
        }

        if ($submittedMarks !== []) {
            $addable = $addablePeople ?? self::addablePeople($booking);

            foreach ($addable as $attendee) {
                $userId = (string) $attendee->getKey();

                if (! isset($submittedMarks[$userId]) || isset($included[$userId])) {
                    continue;
                }

                $mark = self::validMark($submittedMarks[$userId]);

                if ($mark === null) {
                    continue;
                }

                $needs[] = [
                    'user_id' => $userId,
                    'name' => $attendee->name,
                    'avatar_url' => Avatars::userUrl($attendee, 64),
                    'mark' => $mark,
                ];
            }
        }

        return [
            'needs_confirming' => self::sortRows($needs),
            'confirmed' => self::sortRows($confirmed),
        ];
    }

    /**
     * Eligible additions match the Filament picker: declined or awaiting-response attendees,
     * plus current non-suspended team members who are not already on the booking.
     *
     * @param  list<string>  $excludedIds
     * @return Collection<int, User>
     */
    public static function addablePeople(Booking $booking, array $excludedIds = []): Collection
    {
        $booking->loadMissing(['attendees', 'team']);

        if ($booking->team === null) {
            return new Collection;
        }

        $listed = array_map(strval(...), $excludedIds);
        $attendeeIds = $booking->attendees->map(fn (User $user): string => (string) $user->getKey())->all();

        $fromBooking = $booking->attendees
            ->filter(function (User $attendee) use ($listed): bool {
                if (in_array((string) $attendee->getKey(), $listed, true)) {
                    return false;
                }

                $attendance = $attendee->attendance;

                return $attendance !== null && ($attendance->isDeclined() || $attendance->needsAction());
            });

        $fromTeam = $booking->team->members()
            ->where('users.suspended', false)
            ->whereKeyNot([...$listed, ...$attendeeIds])
            ->orderBy('users.name')
            ->get();

        return $fromBooking
            ->concat($fromTeam)
            ->unique(fn (User $attendee): string => (string) $attendee->getKey())
            ->sortBy(fn (User $attendee): string => $attendee->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * @param  list<array{user_id: string, name: string, avatar_url: string, mark: ?string}>  $rows
     * @return list<array{user_id: string, name: string, avatar_url: string, mark: ?string}>
     */
    private static function sortRows(array $rows): array
    {
        usort($rows, fn (array $first, array $second): int => strnatcasecmp($first['name'], $second['name']));

        return $rows;
    }

    private static function validMark(mixed $mark): ?string
    {
        return is_string($mark) && in_array($mark, [
            ConfirmAttendanceAction::MARK_CONFIRM,
            ConfirmAttendanceAction::MARK_DECLINE,
            ConfirmAttendanceAction::MARK_SKIP,
        ], true)
            ? $mark
            : null;
    }

    public static function mayAddTeamMember(Booking $booking, User $person): bool
    {
        $booking->loadMissing('team');

        return $booking->team !== null
            && ! $person->isSuspended()
            && $booking->team->members()
                ->where('users.suspended', false)
                ->whereKey($person->getKey())
                ->exists();
    }

    /**
     * @return list<SelectOption>
     */
    public static function markOptions(): array
    {
        return [
            new SelectOption(
                value: ConfirmAttendanceAction::MARK_SKIP,
                label: __('Not marked'),
                icon: Heroicon::OutlinedMinus,
                color: Palette::neutral(),
            ),
            new SelectOption(
                value: ConfirmAttendanceAction::MARK_CONFIRM,
                label: __('Attended'),
                icon: Heroicon::OutlinedCheck,
                color: Palette::positive(),
            ),
            new SelectOption(
                value: ConfirmAttendanceAction::MARK_DECLINE,
                label: __('Did not attend'),
                icon: Heroicon::OutlinedXMark,
                color: Palette::destructive(),
            ),
        ];
    }
}
