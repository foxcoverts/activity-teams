<?php

namespace App\Models;

use App\Casts\AsSequence;
use App\Casts\AsTimezone;
use App\Contracts\Commentable;
use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Enums\TeamFeature;
use App\Filament\Support\Person;
use App\Support\BookingRevisionSignificance;
use App\Support\Coords;
use App\Support\Location;
use Carbon\CarbonInterface;
use Carbon\CarbonTimeZone;
use Database\Factories\BookingFactory;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity as ActivityLog;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string|null $team_id
 * @property string|null $activity_id
 * @property string|null $audience_id
 * @property string|null $activity_label
 * @property string $venue_id
 * @property-read Carbon|null $start_at
 * @property-write \DateTimeInterface|string $start_at
 * @property-read Carbon|null $end_at
 * @property-write \DateTimeInterface|string $end_at
 * @property-read CarbonTimeZone|null $timezone
 * @property-write \DateTimeZone|string $timezone
 * @property BookingStatus $status
 * @property string|null $group_name
 * @property string|null $notes
 * @property string|null $lead_instructor_id
 * @property string|null $lead_instructor_notes
 * @property Carbon|null $lead_needed_at
 * @property bool $requires_lead_instructor
 * @property int $sequence
 * @property Carbon|null $debrief_nudged_at
 * @property Carbon|null $debrief_week_nudged_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EloquentCollection<int, ActivityLog> $activities
 * @property-read int|null $activities_count
 * @property-read EloquentCollection<int, ActivityLog> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read Activity|null $activity
 * @property-read BookingAttendance|null $attendance
 * @property-read EloquentCollection<int, User> $attendees
 * @property-read int|null $attendees_count
 * @property-read Audience|null $audience
 * @property-read EloquentCollection<int, Comment> $comments
 * @property-read int|null $comments_count
 * @property-read Coords|null $coords
 * @property-read BookingDebrief|null $debrief
 * @property-read string $display_name
 * @property-read string $uid
 * @property-read User|null $leadInstructor
 * @property-read Location|null $location
 * @property-read EloquentCollection<int, LogbookEntry> $logbookEntries
 * @property-read int|null $logbook_entries_count
 * @property-read EloquentCollection<int, Booking> $related
 * @property-read int|null $related_count
 * @property-read EloquentCollection<int, Task> $tasks
 * @property-read int|null $tasks_count
 * @property-read Team|null $team
 * @property-read Venue|null $venue
 *
 * @method static Builder<static>|Booking attendeeStatus(\App\Models\User $attendee, array<int, \App\Enums\BookingAttendeeStatus> $status = [])
 * @method static Builder<static>|Booking beforeToday()
 * @method static \Database\Factories\BookingFactory factory($count = null, $state = [])
 * @method static Builder<static>|Booking forUser(\App\Models\User $user)
 * @method static Builder<static>|Booking newModelQuery()
 * @method static Builder<static>|Booking newQuery()
 * @method static Builder<static>|Booking notCancelled()
 * @method static Builder<static>|Booking ordered()
 * @method static Builder<static>|Booking overlapping(\Carbon\CarbonInterface $from, \Carbon\CarbonInterface $to)
 * @method static Builder<static>|Booking todayOrFuture()
 *
 * @implements Commentable<$this>
 *
 * @phpstan-consistent-constructor
 *
 * @method static Builder<static>|Booking query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'activity_id',
    'audience_id',
    'activity_label',
    'venue_id',
    'start_at',
    'end_at',
    'timezone',
    'status',
    'group_name',
    'notes',
    'lead_instructor_id',
    'lead_instructor_notes',
    'lead_needed_at',
    'requires_lead_instructor',
])]
class Booking extends Model implements Commentable
{
    use Concerns\HasComments;
    use Concerns\HasSequence;
    use Concerns\HasUid;
    use Concerns\PrunesInboxOnDelete;

    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;

    protected $attributes = [
        'status' => BookingStatus::Tentative->value,
        'requires_lead_instructor' => true,
    ];

    public ?string $cancellationReason = null;

    public ?string $privateVenueIdForDeletion = null;

    public bool $privateVenueDetailsChanged = false;

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'status' => BookingStatus::class,
            'sequence' => AsSequence::class,
            'timezone' => AsTimezone::class,
            'requires_lead_instructor' => 'boolean',
            'lead_needed_at' => 'datetime',
            'debrief_nudged_at' => 'datetime',
            'debrief_week_nudged_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Booking $booking): void {
            $booking->activity_label = filled($booking->activity_label)
                ? trim((string) $booking->activity_label)
                : null;

            $tenant = Filament::getTenant();

            if (blank($booking->team_id) && $tenant instanceof Team) {
                $booking->team_id = $tenant->getKey();
            }

            if (blank($booking->team_id)) {
                throw ValidationException::withMessages([
                    'team_id' => __('Choose a team.'),
                ]);
            }

            $team = Team::query()->find($booking->team_id);

            if ($team === null) {
                return;
            }

            if (blank($booking->group_name)) {
                $booking->group_name = null;
            }

            $activityAssignmentChanging = ! $booking->exists
                || $booking->isDirty(['activity_id', 'audience_id', 'activity_label', 'team_id']);

            if (blank($booking->activity_id)) {
                if (blank($booking->activity_label)) {
                    throw ValidationException::withMessages([
                        'activity_label' => __('Enter an activity name.'),
                    ]);
                }

                $booking->audience_id = null;
            } elseif ($activityAssignmentChanging) {
                if (! $team->activities()->whereKey($booking->activity_id)->exists()) {
                    throw ValidationException::withMessages([
                        'activity_id' => __('Choose an activity this team has been given.'),
                    ]);
                }

                if (blank($booking->audience_id) || ! $booking->hasOfferedAudience()) {
                    throw ValidationException::withMessages([
                        'audience_id' => __('Choose an audience this activity offers.'),
                    ]);
                }
            }

            if (
                filled($booking->activity_id)
                && blank($booking->activity_label)
                && Activity::query()
                    ->whereKey($booking->activity_id)
                    ->where('requires_activity_label', true)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'activity_label' => __('Enter an activity name.'),
                ]);
            }

            if ($booking->isDirty('requires_lead_instructor')) {
                if (! $booking->requires_lead_instructor) {
                    $booking->lead_instructor_id = null;
                } elseif ($booking->isConfirmed() && blank($booking->lead_instructor_id)) {
                    $booking->status = BookingStatus::Tentative;
                }
            }

            if (
                filled($booking->lead_instructor_id)
                && (! $booking->exists || $booking->isDirty(['activity_id', 'audience_id', 'lead_instructor_id']))
            ) {
                $lead = User::query()->find($booking->lead_instructor_id);

                if (! $lead instanceof User || ! $booking->metBy($lead)) {
                    throw ValidationException::withMessages([
                        'audience_id' => __('The lead instructor must be qualified for this activity.'),
                    ]);
                }
            }

            $venueAssignmentChanging = ! $booking->exists
                || $booking->isDirty(['venue_id', 'team_id']);

            if ($venueAssignmentChanging && filled($booking->venue_id)) {
                $hasCatalogVenue = $team->venues()->whereKey($booking->venue_id)->exists();
                $hasPrivateVenue = $booking->exists
                    && Venue::query()->onlyPrivate()
                        ->whereKey($booking->venue_id)
                        ->where('booking_id', $booking->getKey())
                        ->exists();

                if (! $hasCatalogVenue && ! $hasPrivateVenue) {
                    throw ValidationException::withMessages([
                        'venue_id' => __('Choose a venue this team has been given.'),
                    ]);
                }
            }
        });

        static::deleting(function (Booking $booking): void {
            if (
                Venue::query()->onlyPrivate()
                    ->whereKey($booking->venue_id)
                    ->where('booking_id', $booking->getKey())
                    ->exists()
            ) {
                $booking->privateVenueIdForDeletion = (string) $booking->venue_id;
            }

            $booking->loadMissing(['activity', 'venue', 'logbookEntries']);

            foreach ($booking->logbookEntries as $entry) {
                $entry->applyBookingSnapshot($booking);
                $entry->booking_id = null;
                $entry->save();
            }
        });

        static::deleted(function (Booking $booking): void {
            if ($booking->privateVenueIdForDeletion !== null) {
                Venue::query()->withPrivate()->find($booking->privateVenueIdForDeletion)?->delete();
            }
        });
    }

    /**
     * iCalendar SEQUENCE revisions (RFC 5545): schedule, status, venue, timezone,
     * group, and the effective activity/audience title. Raw activity_id /
     * audience_id remaps that leave activityTitle() / contextLabel() unchanged
     * do not bump (see BookingRevisionSignificance).
     */
    protected function sequenced(): array
    {
        return [
            'activity_label',
            'start_at',
            'end_at',
            'venue_id',
            'status',
            'group_name',
            'timezone',
        ];
    }

    public function updateSequence(): static
    {
        $sequenceColumn = $this->getSequenceColumn();

        if (! is_null($sequenceColumn) && ! $this->isDirty($sequenceColumn)) {
            if (! $this->exists) {
                $this->{$sequenceColumn} = $this->freshSequence();
            } elseif (BookingRevisionSignificance::forPendingSave($this)->affectsCalendar()) {
                $this->{$sequenceColumn}++;
            }
        }

        return $this;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => $this->activityDescription($eventName));
    }

    public function activityDescription(string $eventName): string
    {
        $previous = $this->oldAttributes['status'] ?? null;
        $previous = $previous instanceof BookingStatus ? $previous->value : $previous;

        if (
            $eventName === 'updated'
            && $this->status === BookingStatus::Cancelled
            && $previous !== BookingStatus::Cancelled->value
            && filled($this->cancellationReason)
        ) {
            return $this->cancellationReason;
        }

        return $eventName;
    }

    /**
     * @return MorphMany<ActivityLog, $this>
     */
    public function activities(): MorphMany
    {
        return $this->activitiesAsSubject()->with('causer')->latest();
    }

    public function isLead(User $user): bool
    {
        return $this->lead_instructor_id !== null
            && $this->lead_instructor_id === $user->getKey();
    }

    /**
     * @return Collection<int, User>
     */
    public function acceptedAttendees(): Collection
    {
        $this->loadMissing('attendees');

        return $this->attendees
            ->filter(fn (User $attendee): bool => $attendee->attendance?->isAccepted() ?? false)
            ->values();
    }

    public function isOnOrAfterSessionDay(): bool
    {
        if ($this->start_at === null) {
            return false;
        }

        $timezone = $this->timezone;
        $sessionDay = $this->start_at->copy()->setTimezone($timezone)->startOfDay();

        return ! today($timezone)->lt($sessionDay);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function leadOptions(): array
    {
        $attendees = $this->acceptedAttendees()
            ->filter(fn (User $user): bool => $this->metBy($user))
            ->values();

        $options = [];

        foreach ([__('Adult') => false, __('Under 18') => true] as $label => $under18) {
            $group = $attendees
                ->filter(fn (User $user): bool => $user->isUnder18() === $under18)
                ->mapWithKeys(fn (User $user): array => [
                    (string) $user->getKey() => Person::optionLabel($user),
                ])
                ->all();

            if ($group !== []) {
                $options[$label] = $group;
            }
        }

        return $options;
    }

    public function metBy(User $user): bool
    {
        return blank($this->activity_id)
            || ($this->activityAudience()?->metBy($user, $this) ?? false);
    }

    public function requiresQualification(): bool
    {
        return $this->activityAudience()?->requiresQualification($this) ?? false;
    }

    public function hasOfferedAudience(): bool
    {
        return $this->activityAudience() instanceof ActivityAudience;
    }

    public function activityAudience(): ?ActivityAudience
    {
        if (blank($this->activity_id) || blank($this->audience_id)) {
            return null;
        }

        if (
            $this->relationLoaded('activity')
            && (string) $this->activity?->getKey() === (string) $this->activity_id
            && $this->activity?->relationLoaded('activityAudiences')
        ) {
            return $this->activity->activityAudiences->first(
                fn (ActivityAudience $pairing): bool => (string) $pairing->audience_id === (string) $this->audience_id,
            );
        }

        return ActivityAudience::query()
            ->where('activity_id', $this->activity_id)
            ->where('audience_id', $this->audience_id)
            ->first();
    }

    public function qualificationAsOf(): CarbonInterface
    {
        return $this->end_at->copy()->setTimezone($this->timezone)->startOfDay();
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function activityTitle(): string
    {
        if (filled($this->activity_label)) {
            return (string) $this->activity_label;
        }

        $this->loadMissing('activity');

        return (string) ($this->activity->name ?? '');
    }

    /**
     * "Original activity: …" when a custom label hides the catalog activity. Only the team's managers see it.
     */
    public function originalActivityNoteFor(?User $viewer): ?string
    {
        if (blank($this->activity_label) || ! $viewer instanceof User) {
            return null;
        }

        $this->loadMissing(['activity', 'team']);

        if ($this->activity === null || $this->team === null || ! $viewer->manages($this->team)) {
            return null;
        }

        return __('Original activity: :name', ['name' => $this->activity->name]);
    }

    /**
     * @return BelongsTo<Audience, $this>
     */
    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class)->withoutGlobalScope('catalog');
    }

    /**
     * Keys marked required for this booking's activity at its venue.
     * A key that covers one of these is not itself required.
     *
     * @return EloquentCollection<int, Lock>
     */
    public function requiredLocks(): EloquentCollection
    {
        if (blank($this->activity_id) || blank($this->venue_id)) {
            return new EloquentCollection;
        }

        return Lock::query()
            ->whereHas('requirements', function (Builder $requirements): void {
                $requirements
                    ->where('activity_id', $this->activity_id)
                    ->where('venue_id', $this->venue_id);
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * @return BelongsToMany<User, $this, BookingAttendance, 'attendance'>
     */
    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withTimestamps()
            ->withPivot(
                'comment',
                'status',
                'token',
                'calendar_imip_at',
                'declined_sessions',
                'attendance_confirmed_at',
                'logbook_ignored_at',
                'logbook_nudged_at',
            )->as('attendance')
            ->using(BookingAttendance::class);
    }

    /**
     * @return HasOne<BookingDebrief, $this>
     */
    public function debrief(): HasOne
    {
        return $this->hasOne(BookingDebrief::class);
    }

    /**
     * @return HasMany<LogbookEntry, $this>
     */
    public function logbookEntries(): HasMany
    {
        return $this->hasMany(LogbookEntry::class);
    }

    public function needsDebrief(): bool
    {
        $this->loadMissing(['team', 'debrief']);

        if (
            $this->team === null
            || ! $this->team->featureEnabled(TeamFeature::Debrief)
            || $this->isCancelled()
            || $this->debrief !== null
            || $this->end_at === null
            || ! $this->end_at->isPast()
            || ! $this->isConfirmed() && (! $this->isTentative() || $this->lead_instructor_id === null)
        ) {
            return false;
        }

        $activatedAt = $this->team->featureActivatedAt(TeamFeature::Debrief);

        return $activatedAt !== null
            && $this->end_at->greaterThanOrEqualTo($activatedAt);
    }

    public function attendeeHasCalendarChannel(User $attendee): bool
    {
        $loaded = $this->relationLoaded('attendees')
            ? $this->attendees->find($attendee->id)
            : null;

        if ($loaded?->attendance instanceof BookingAttendance) {
            return $loaded->attendance->hasCalendarChannel();
        }

        $pivot = $this->attendees()->whereKey($attendee->getKey())->first()?->attendance;

        return $pivot instanceof BookingAttendance && $pivot->hasCalendarChannel();
    }

    public function markCalendarChannel(User $attendee): void
    {
        $this->attendees()->updateExistingPivot($attendee->getKey(), [
            'calendar_imip_at' => now(),
        ]);

        if ($this->relationLoaded('attendees')) {
            $this->unsetRelation('attendees');
        }
    }

    public function clearCalendarChannel(User $attendee): void
    {
        $this->attendees()->updateExistingPivot($attendee->getKey(), [
            'calendar_imip_at' => null,
        ]);

        if ($this->relationLoaded('attendees')) {
            $this->unsetRelation('attendees');
        }
    }

    /**
     * @return BelongsToMany<Booking, $this>
     */
    public function related(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'booking_related', 'booking_id', 'related_id')
            ->with('activity')
            ->oldest('bookings.start_at')
            ->oldest('bookings.end_at');
    }

    public function relate(self $other): void
    {
        if ((string) $this->getKey() === (string) $other->getKey()) {
            return;
        }

        if ((string) $this->team_id !== (string) $other->team_id) {
            throw ValidationException::withMessages([
                'related_id' => __('Choose a booking from this team.'),
            ]);
        }

        $this->related()->syncWithoutDetaching([$other->getKey()]);
        $other->related()->syncWithoutDetaching([$this->getKey()]);
    }

    public function unrelate(self $other): void
    {
        $this->related()->detach($other->getKey());
        $other->related()->detach($this->getKey());
    }

    /**
     * @return BelongsToMany<Task, $this>
     */
    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'booking_task');
    }

    public function attachTask(Task $task): void
    {
        if ((string) $this->team_id !== (string) $task->team_id) {
            throw ValidationException::withMessages([
                'task_id' => __('Choose a task from this team.'),
            ]);
        }

        $this->tasks()->syncWithoutDetaching([$task->getKey()]);
    }

    public function detachTask(Task $task): void
    {
        $this->tasks()->detach($task->getKey());
    }

    public function relatedLabel(): string
    {
        $start = $this->start_at->copy()->setTimezone($this->timezone);
        $start->locale(app()->getLocale());

        return collect([
            $start->isoFormat('ddd D MMM YYYY HH:mm'),
            ...$this->titleParts(),
        ])->implode(' · ');
    }

    /**
     * Display name then start, for digest and catch-up lists.
     */
    public function scheduleLabel(): string
    {
        $parts = $this->titleParts();

        if ($this->start_at !== null) {
            $parts[] = $this->start_at->copy()
                ->setTimezone($this->timezone)
                ->format('j M Y, H:i');
        }

        return collect($parts)->implode(' · ');
    }

    public function icsSummary(): string
    {
        return collect($this->titleParts())->implode(' — ');
    }

    /**
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => collect($this->titleParts())->implode(' · '));
    }

    /**
     * Activity always, then group if set otherwise audience — never both.
     *
     * @return list<string>
     */
    public function titleParts(): array
    {
        $this->loadMissing('activity', 'audience');

        return array_values(array_filter([
            $this->activityTitle(),
            $this->contextLabel(),
        ], filled(...)));
    }

    /**
     * Group if set, otherwise audience — the second half of display titles.
     */
    public function contextLabel(): ?string
    {
        if (filled($this->group_name)) {
            return (string) $this->group_name;
        }

        $this->loadMissing('audience');

        return $this->audience?->name;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function leadInstructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_instructor_id');
    }

    public function suggestedOperatingHours(): ?float
    {
        if ($this->start_at === null || $this->end_at === null) {
            return null;
        }

        $hours = $this->start_at->diffInHours($this->end_at);

        if ($hours <= 0) {
            return null;
        }

        return round($hours, 2);
    }

    public function isPast(): bool
    {
        return $this->end_at?->isPast() ?? false;
    }

    public function acceptsInvites(): bool
    {
        return ! $this->isPast() && ! $this->isCancelled();
    }

    public function isCancelled(): bool
    {
        return $this->status === BookingStatus::Cancelled;
    }

    public function isConfirmed(): bool
    {
        return $this->status === BookingStatus::Confirmed;
    }

    public function isTentative(): bool
    {
        return $this->status === BookingStatus::Tentative;
    }

    /**
     * @param  Builder<static>  $bookings
     */
    protected function scopeOrdered(Builder $bookings): void
    {
        $bookings->oldest('start_at')->oldest('end_at');
    }

    /**
     * @param  Builder<static>  $bookings
     */
    protected function scopeNotCancelled(Builder $bookings): void
    {
        $bookings->whereNot('bookings.status', BookingStatus::Cancelled);
    }

    /**
     * @param  Builder<static>  $bookings
     */
    protected function scopeTodayOrFuture(Builder $bookings): void
    {
        $bookings->whereDate('end_at', '>=', Date::now());
    }

    /**
     * @param  Builder<static>  $bookings
     */
    protected function scopeBeforeToday(Builder $bookings): void
    {
        $bookings->whereDate('end_at', '<', Date::now());
    }

    /**
     * Bookings whose timeframe intersects [$from, $to] (inclusive).
     *
     * @param  Builder<static>  $bookings
     */
    protected function scopeOverlapping(Builder $bookings, CarbonInterface $from, CarbonInterface $to): void
    {
        $bookings
            ->where($bookings->getModel()->qualifyColumn('end_at'), '>=', $from)
            ->where($bookings->getModel()->qualifyColumn('start_at'), '<=', $to);
    }

    /**
     * @param  Builder<static>  $bookings
     * @param  BookingAttendeeStatus[]  $status
     */
    protected function scopeAttendeeStatus(Builder $bookings, User $attendee, array $status = []): void
    {
        $bookings->whereHas('attendees', function (Builder $query) use ($attendee, $status): void {
            $query->where('user_id', $attendee->id);
            if ($status === []) {
                $query->whereNot('status', BookingAttendeeStatus::Declined);
            } else {
                $query->whereIn('status', $status);
            }
        });
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function commentTeam(): ?Team
    {
        $this->loadMissing('team');

        return $this->team;
    }

    /**
     * Get the name of the booking location.
     *
     * @return Attribute<?Location, never>
     */
    protected function location(): Attribute
    {
        return Attribute::make(
            get: fn (): ?Location => $this->venue?->location
        );
    }

    /**
     * @return Attribute<?Coords, never>
     */
    protected function coords(): Attribute
    {
        return Attribute::make(
            get: fn (): ?Coords => $this->venue?->coords
        );
    }

    /**
     * @param  Builder<static>  $bookings
     */
    protected function scopeForUser(Builder $bookings, User $user): void
    {
        if ($user->isSuspended()) {
            $bookings->whereRaw('0 = 1');

            return;
        }

        $bookings->where(function (Builder $query) use ($user): void {
            $query->attendeeStatus($user)
                ->orWhere(function (Builder $confirmed) use ($user): void {
                    $confirmed->where('status', BookingStatus::Confirmed)
                        ->whereHas('team', function (Builder $teams) use ($user): void {
                            $teams->whereHas('members', fn (Builder $members) => $members->whereKey($user->getKey()));
                        });
                })
                ->orWhereHas('team', function (Builder $teams) use ($user): void {
                    $teams->whereHas('managers', fn (Builder $managers) => $managers->whereKey($user->getKey()));
                });
        });
    }
}
