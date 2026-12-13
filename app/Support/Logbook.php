<?php

namespace App\Support;

use App\Actions\RespondToBookingAction;
use App\Enums\BookingAttendeeStatus;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\LogbookEntry;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class Logbook
{
    /**
     * Suggested roles for free-text entry (datalist), seniority first.
     *
     * @return list<string>
     */
    public function roleSuggestions(): array
    {
        return [
            'Supervisor',
            'Instructor',
            'Assistant',
            'Coaching Session',
            'Observer',
            'Personal Climbing',
        ];
    }

    /**
     * Accepted attendance with no entry, not ignored, session day on or before today.
     *
     * @return Builder<Booking>
     */
    public function outstandingQuery(User $user): Builder
    {
        $query = Booking::query();

        // Personal outstanding spans every team; Filament's Teams tenancy scope
        // would otherwise hide other tenants' sessions from the nav badge.
        $tenancyScope = Filament::getCurrentPanel()?->getTenancyScopeName();

        if (is_string($tenancyScope)) {
            $query->withoutGlobalScope($tenancyScope);
        }

        return $query
            ->notCancelled()
            ->with(['activity', 'audience', 'venue', 'team', 'debrief'])
            ->whereHas(
                'attendees',
                fn (Builder $query) => $query
                    ->where('users.id', $user->getKey())
                    ->where('booking_user.status', BookingAttendeeStatus::Accepted->value)
                    ->whereNull('booking_user.logbook_ignored_at'),
            )
            ->whereDoesntHave(
                'logbookEntries',
                fn (Builder $query) => $query->where('user_id', $user->getKey()),
            )
            ->whereNotNull('end_at')
            ->orderByDesc('end_at');
    }

    /**
     * @return Collection<int, Booking>
     */
    public function outstanding(User $user): Collection
    {
        return $this->outstandingQuery($user)
            ->get()
            ->filter(fn (Booking $booking): bool => $this->sessionDayIsDue($booking))
            ->values();
    }

    public function outstandingCount(User $user): int
    {
        return $this->outstanding($user)->count();
    }

    /**
     * @return Builder<LogbookEntry>
     */
    public function entriesQuery(User $user): Builder
    {
        return LogbookEntry::query()
            ->whereBelongsTo($user)
            ->with(['booking.activity', 'booking.audience', 'booking.venue', 'booking.team'])
            ->leftJoin('bookings', 'bookings.id', '=', 'logbook_entries.booking_id')
            ->orderByDesc(DB::raw(
                "COALESCE(bookings.end_at, TIMESTAMP(logbook_entries.occurred_on, COALESCE(logbook_entries.start_time, '00:00:00')))"
            ))
            ->select('logbook_entries.*');
    }

    public function sessionDayIsDue(Booking $booking): bool
    {
        if ($booking->end_at === null) {
            return false;
        }

        $timezone = $booking->timezone ?? config('app.timezone');
        $sessionDay = $booking->end_at->copy()->timezone($timezone)->startOfDay();

        return ! $sessionDay->gt(now($timezone)->startOfDay());
    }

    /**
     * @param  array{hours?: mixed, participant_count?: mixed, weather?: mixed, notes?: mixed, role?: mixed}  $data
     */
    public function add(User $user, Booking $booking, array $data = [], bool $prefillFromDebrief = true): LogbookEntry
    {
        $this->assertCanManage($user, $booking);

        if (LogbookEntry::query()->where('user_id', $user->getKey())->where('booking_id', $booking->getKey())->exists()) {
            throw ValidationException::withMessages([
                'booking' => __('This session is already in your logbook.'),
            ]);
        }

        $entry = new LogbookEntry([
            'user_id' => $user->getKey(),
            'booking_id' => $booking->getKey(),
            'hours' => $data['hours'] ?? null,
            'participant_count' => $data['participant_count'] ?? null,
            'weather' => $data['weather'] ?? null,
            'notes' => $data['notes'] ?? null,
            'role' => filled($data['role'] ?? null) ? (string) $data['role'] : null,
        ]);

        $entry->applyBookingSnapshot($booking);

        if ($prefillFromDebrief && $this->fieldsAreBlank($entry)) {
            $booking->loadMissing('debrief');

            if ($booking->debrief !== null) {
                $entry->applyDebriefFields($booking->debrief);
            }

            if ($entry->hours === null) {
                $entry->hours = $booking->suggestedOperatingHours();
            }
        }

        $entry->save();

        $booking->attendees()->syncWithoutDetaching([
            $user->getKey() => [
                'logbook_ignored_at' => null,
            ],
        ]);

        return $entry;
    }

    /**
     * @param  array{
     *     occurred_on?: mixed,
     *     start_time?: mixed,
     *     activity_label?: mixed,
     *     venue_name?: mixed,
     *     role?: mixed,
     *     hours?: mixed,
     *     participant_count?: mixed,
     *     weather?: mixed,
     *     notes?: mixed
     * }  $data
     */
    public function addExternal(User $user, array $data): LogbookEntry
    {
        $activityLabel = filled($data['activity_label'] ?? null) ? trim((string) $data['activity_label']) : null;
        $venueName = filled($data['venue_name'] ?? null) ? trim((string) $data['venue_name']) : null;

        $errors = $this->externalIdentityErrors(
            occurredOn: $data['occurred_on'] ?? null,
            activityLabel: $activityLabel,
            venueName: $venueName,
        );

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $occurredOn = Carbon::parse($data['occurred_on'])->toDateString();
        $startTime = $this->normaliseStartTime($data['start_time'] ?? null);

        $entry = new LogbookEntry([
            'user_id' => $user->getKey(),
            'booking_id' => null,
            'occurred_on' => $occurredOn,
            'start_time' => $startTime,
            'timezone' => config('app.timezone'),
            'activity_label' => $activityLabel,
            'venue_name' => $venueName,
            'role' => filled($data['role'] ?? null) ? trim((string) $data['role']) : null,
            'hours' => $data['hours'] ?? null,
            'participant_count' => $data['participant_count'] ?? null,
            'weather' => filled($data['weather'] ?? null) ? (string) $data['weather'] : null,
            'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
        ]);

        $entry->save();

        return $entry;
    }

    /**
     * Prefill values for the add form from the debrief when present, else booking duration for hours.
     *
     * @return array{hours: mixed, participant_count: mixed, weather: mixed, notes: null, role: string, debrief_notes: ?string}
     */
    public function addFormState(Booking $booking): array
    {
        $booking->loadMissing('debrief');
        $debrief = $booking->debrief;

        return [
            'hours' => $debrief?->hours ?? $booking->suggestedOperatingHours(),
            'participant_count' => $debrief?->participant_count,
            'weather' => $debrief?->weather?->label(),
            'notes' => null,
            'role' => 'Instructor',
            'debrief_notes' => $debrief?->notes,
        ];
    }

    /**
     * @param  array{
     *     occurred_on?: mixed,
     *     start_time?: mixed,
     *     activity_label?: mixed,
     *     venue_name?: mixed,
     *     role?: mixed,
     *     hours?: mixed,
     *     participant_count?: mixed,
     *     weather?: mixed,
     *     notes?: mixed
     * }  $data
     */
    public function update(User $user, LogbookEntry $entry, array $data): LogbookEntry
    {
        if ((string) $entry->user_id !== (string) $user->getKey()) {
            throw ValidationException::withMessages([
                'entry' => __('You can only edit your own logbook entries.'),
            ]);
        }

        $entry->fill([
            'hours' => $data['hours'] ?? null,
            'participant_count' => $data['participant_count'] ?? null,
            'weather' => $data['weather'] ?? null,
            'notes' => $data['notes'] ?? null,
            'role' => filled($data['role'] ?? null) ? trim((string) $data['role']) : null,
        ]);

        if (! $entry->isLinkedToBooking()) {
            $activityLabel = filled($data['activity_label'] ?? null) ? trim((string) $data['activity_label']) : null;
            $venueName = filled($data['venue_name'] ?? null) ? trim((string) $data['venue_name']) : null;

            $errors = $this->externalIdentityErrors(
                occurredOn: $data['occurred_on'] ?? null,
                activityLabel: $activityLabel,
                venueName: $venueName,
            );

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $entry->fill([
                'occurred_on' => Carbon::parse($data['occurred_on'])->toDateString(),
                'start_time' => $this->normaliseStartTime($data['start_time'] ?? null),
                'activity_label' => $activityLabel,
                'venue_name' => $venueName,
            ]);
        }

        $entry->save();

        return $entry;
    }

    public function copyFromDebrief(User $user, LogbookEntry $entry): LogbookEntry
    {
        if ((string) $entry->user_id !== (string) $user->getKey()) {
            throw ValidationException::withMessages([
                'entry' => __('You can only edit your own logbook entries.'),
            ]);
        }

        $entry->loadMissing('booking.debrief');
        $debrief = $entry->booking?->debrief;

        if ($debrief === null) {
            throw ValidationException::withMessages([
                'entry' => __('This booking has no debrief to copy from.'),
            ]);
        }

        $entry->applyDebriefFields($debrief);
        $entry->save();

        return $entry;
    }

    public function ignore(User $user, Booking $booking): void
    {
        $this->acceptedAttendance($user, $booking);

        $booking->attendees()->syncWithoutDetaching([
            $user->getKey() => [
                'logbook_ignored_at' => now(),
            ],
        ]);
    }

    public function remove(User $user, LogbookEntry $entry): void
    {
        if ((string) $entry->user_id !== (string) $user->getKey()) {
            throw ValidationException::withMessages([
                'entry' => __('You can only remove your own logbook entries.'),
            ]);
        }

        DB::transaction(function () use ($user, $entry): void {
            $booking = $entry->booking;

            $entry->delete();

            if ($booking instanceof Booking) {
                $this->ignore($user, $booking);
            }
        });
    }

    public function decline(User $user, Booking $booking): void
    {
        try {
            (new RespondToBookingAction($booking))(
                $user,
                BookingAttendeeStatus::Declined,
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'booking' => $exception->getMessage(),
            ]);
        }
    }

    public function canDecline(Booking $booking): bool
    {
        return $booking->acceptsInvites();
    }

    public function canAdd(User $user, Booking $booking): bool
    {
        $attendance = $booking->attendees()->find($user->getKey())?->attendance;

        if ($booking->isCancelled()) {
            return false;
        }

        if (! $attendance instanceof BookingAttendance || ! $attendance->isAccepted()) {
            return false;
        }

        if (! $this->sessionDayIsDue($booking)) {
            return false;
        }

        return ! LogbookEntry::query()
            ->where('user_id', $user->getKey())
            ->where('booking_id', $booking->getKey())
            ->exists();
    }

    /**
     * Catalog activity names from the member’s teams (datalist suggestions).
     *
     * @return list<string>
     */
    public function activitySuggestions(User $user): array
    {
        $teamIds = $user->teams()->pluck('teams.id');

        if ($teamIds->isEmpty()) {
            return [];
        }

        return Activity::query()
            ->whereHas('teams', fn (Builder $query) => $query->whereIn('teams.id', $teamIds))
            ->orderBy('name')
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Catalog venue names from the member’s teams (datalist suggestions).
     *
     * @return list<string>
     */
    public function venueSuggestions(User $user): array
    {
        $teamIds = $user->teams()->pluck('teams.id');

        if ($teamIds->isEmpty()) {
            return [];
        }

        return Venue::query()
            ->whereHas('teams', fn (Builder $query) => $query->whereIn('teams.id', $teamIds))
            ->orderBy('name')
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Stable export / table filter contract.
     *
     * @param  array{from?: mixed, to?: mixed, activity?: mixed, team?: mixed}  $filters
     * @return array{from?: string, to?: string, activity?: list<string>, team?: string}
     */
    public function normalisedFilters(array $filters): array
    {
        $from = filled($filters['from'] ?? null) ? Carbon::parse($filters['from'])->toDateString() : null;
        $to = filled($filters['to'] ?? null) ? Carbon::parse($filters['to'])->toDateString() : null;
        $team = filled($filters['team'] ?? null) ? (string) $filters['team'] : null;

        $activity = collect(Arr::wrap($filters['activity'] ?? []))
            ->filter(fn (mixed $value): bool => filled($value))
            ->map(fn (mixed $value): string => (string) $value)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $normalised = [];

        if ($from !== null) {
            $normalised['from'] = $from;
        }

        if ($to !== null) {
            $normalised['to'] = $to;
        }

        if ($activity !== []) {
            $normalised['activity'] = $activity;
        }

        if ($team !== null && $team !== '') {
            $normalised['team'] = $team;
        }

        return $normalised;
    }

    /**
     * @return array{from?: string, to?: string, activity?: list<string>, team?: string}
     */
    public function filtersFromRequest(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'activity' => ['nullable', 'array'],
            'activity.*' => ['string'],
            'team' => ['nullable', 'string'],
        ]);

        return $this->normalisedFilters($validated);
    }

    /**
     * @param  Builder<LogbookEntry>  $query
     * @param  array{from?: string, to?: string, activity?: list<string>, team?: string}  $filters
     * @return Builder<LogbookEntry>
     */
    public function applyEntryFilters(Builder $query, array $filters): Builder
    {
        $filters = $this->normalisedFilters($filters);

        if (isset($filters['from'])) {
            $from = $filters['from'];
            $query->where(function (Builder $query) use ($from): void {
                $query->where(function (Builder $linked) use ($from): void {
                    $linked->whereNotNull('logbook_entries.booking_id')
                        ->where('bookings.start_at', '>=', Carbon::parse($from)->startOfDay());
                })->orWhere(function (Builder $external) use ($from): void {
                    $external->whereNull('logbook_entries.booking_id')
                        ->where('logbook_entries.occurred_on', '>=', $from);
                });
            });
        }

        if (isset($filters['to'])) {
            $to = $filters['to'];
            $query->where(function (Builder $query) use ($to): void {
                $query->where(function (Builder $linked) use ($to): void {
                    $linked->whereNotNull('logbook_entries.booking_id')
                        ->where('bookings.start_at', '<=', Carbon::parse($to)->endOfDay());
                })->orWhere(function (Builder $external) use ($to): void {
                    $external->whereNull('logbook_entries.booking_id')
                        ->where('logbook_entries.occurred_on', '<=', $to);
                });
            });
        }

        if (isset($filters['activity'])) {
            $titles = $filters['activity'];
            $activityIds = Activity::query()
                ->whereIn('name', $titles)
                ->pluck('id')
                ->all();

            $query->where(function (Builder $query) use ($titles, $activityIds): void {
                $query->whereIn('logbook_entries.activity_label', $titles)
                    ->orWhereIn('bookings.activity_label', $titles);

                if ($activityIds !== []) {
                    $query->orWhere(function (Builder $fromCatalog) use ($activityIds): void {
                        $fromCatalog->where(function (Builder $blankLabel): void {
                            $blankLabel->whereNull('bookings.activity_label')
                                ->orWhere('bookings.activity_label', '');
                        })->whereIn('bookings.activity_id', $activityIds);
                    });
                }
            });
        }

        if (isset($filters['team'])) {
            $query->where('bookings.team_id', $filters['team']);
        }

        return $query;
    }

    /**
     * Resolved activity titles that already appear in the member's saved log.
     *
     * @return array<string, string>
     */
    public function activityFilterOptions(User $user): array
    {
        return $this->entriesQuery($user)
            ->get()
            ->map(fn (LogbookEntry $entry): string => $entry->activityTitle())
            ->filter(fn (string $title): bool => $title !== '')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $title): array => [$title => $title])
            ->all();
    }

    /**
     * Teams that already appear in the member's saved log.
     *
     * @return array<string, string>
     */
    public function teamFilterOptions(User $user): array
    {
        return Team::query()
            ->whereIn(
                'id',
                LogbookEntry::query()
                    ->whereBelongsTo($user)
                    ->whereNotNull('booking_id')
                    ->join('bookings', 'bookings.id', '=', 'logbook_entries.booking_id')
                    ->whereNotNull('bookings.team_id')
                    ->select('bookings.team_id'),
            )
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return list<string>
     */
    public function exportHeaders(): array
    {
        return [
            __('Date'),
            __('Time'),
            __('Hours'),
            __('Activity'),
            __('Venue'),
            __('Role'),
            __('Participants'),
            __('Weather'),
            __('Notes'),
        ];
    }

    /**
     * @return list<string|null>
     */
    public function exportRow(LogbookEntry $entry): array
    {
        $start = $entry->sessionStart();

        return [
            $start?->toFormattedDateString(),
            $entry->hasStartTime() ? $start?->format('H:i') : null,
            $entry->hours !== null ? (string) $entry->hours : null,
            $entry->activityTitle() !== '' ? $entry->activityTitle() : null,
            $entry->venueName() !== '' ? $entry->venueName() : null,
            filled($entry->role) ? (string) $entry->role : null,
            $entry->participant_count !== null ? (string) $entry->participant_count : null,
            $entry->weather,
            $entry->notes,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function externalIdentityErrors(mixed $occurredOn, ?string $activityLabel, ?string $venueName): array
    {
        $errors = [];

        if (! filled($occurredOn)) {
            $errors['occurred_on'] = __('Please enter a date.');
        } elseif (Carbon::parse($occurredOn)->startOfDay()->gt(now()->startOfDay())) {
            $errors['occurred_on'] = __('Logbook sessions cannot be dated in the future.');
        }

        if ($activityLabel === null || $activityLabel === '') {
            $errors['activity_label'] = __('Please enter an activity.');
        }

        if ($venueName === null || $venueName === '') {
            $errors['venue_name'] = __('Please enter a venue.');
        }

        return $errors;
    }

    private function normaliseStartTime(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->format('H:i:s');
        }

        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $raw) === 1) {
            $parts = explode(':', $raw);

            return sprintf('%02d:%02d:%02d', (int) $parts[0], (int) $parts[1], (int) ($parts[2] ?? 0));
        }

        return Carbon::parse($raw)->format('H:i:s');
    }

    private function assertCanManage(User $user, Booking $booking): void
    {
        $attendance = $booking->attendees()->find($user->getKey())?->attendance;

        if (! $attendance instanceof BookingAttendance || ! $attendance->isAccepted()) {
            throw ValidationException::withMessages([
                'booking' => __('Confirm attendance on the booking first, or speak to the lead or team manager.'),
            ]);
        }

        if (! $this->sessionDayIsDue($booking)) {
            throw ValidationException::withMessages([
                'booking' => __('Logbook entries can be added from the session day onwards.'),
            ]);
        }
    }

    private function acceptedAttendance(User $user, Booking $booking): BookingAttendance
    {
        $attendance = $booking->attendees()->find($user->getKey())?->attendance;

        if (! $attendance instanceof BookingAttendance || ! $attendance->isAccepted()) {
            throw ValidationException::withMessages([
                'booking' => __('Confirm attendance on the booking first, or speak to the lead or team manager.'),
            ]);
        }

        return $attendance;
    }

    private function fieldsAreBlank(LogbookEntry $entry): bool
    {
        return $entry->hours === null
            && $entry->participant_count === null
            && blank($entry->weather)
            && blank($entry->notes);
    }
}
