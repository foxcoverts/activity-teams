<?php

namespace App\Models;

use App\Casts\AsSequence;
use App\Contracts\Commentable;
use App\Enums\TaskAttendeeStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Events\TaskAssigneeChanged;
use App\Support\Coords;
use App\Support\Location;
use App\Support\OverdueTaskNudge;
use App\Support\TaskOverdue;
use Database\Factories\TaskFactory;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $team_id
 * @property string|null $venue_id
 * @property string $summary
 * @property string|null $description
 * @property TaskPriority $priority
 * @property TaskStatus $status
 * @property Carbon|null $due_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $overdue_notified_at
 * @property int $sequence
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read TaskAttendance|null $attendance
 * @property-read Collection<int, Booking> $bookings
 * @property-read int|null $bookings_count
 * @property-read Collection<int, Comment> $comments
 * @property-read int|null $comments_count
 * @property-read Coords|null $coords
 * @property-read string $uid
 * @property-read Location|null $location
 * @property-read Team|null $team
 * @property-read Venue|null $venue
 *
 * @method static \Database\Factories\TaskFactory factory($count = null, $state = [])
 * @method static Builder<static>|Task forTeam(\App\Models\Team $team)
 * @method static Builder<static>|Task newModelQuery()
 * @method static Builder<static>|Task newQuery()
 * @method static Builder<static>|Task open()
 * @method static Builder<static>|Task orderedForList()
 * @method static Builder<static>|Task visibleTo(\App\Models\User $user)
 *
 * @implements Commentable<$this>
 *
 * @phpstan-consistent-constructor
 *
 * @method static Builder<static>|Task query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'venue_id',
    'summary',
    'description',
    'priority',
    'status',
    'due_at',
    'started_at',
    'completed_at',
])]
class Task extends Model implements Commentable
{
    use Concerns\HasComments;
    use Concerns\HasSequence;
    use Concerns\HasUid;
    use Concerns\PrunesInboxOnDelete;

    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;

    protected $attributes = [
        'status' => TaskStatus::NeedsAction->value,
        'priority' => TaskPriority::Medium->value,
    ];

    public ?string $privateVenueIdForDeletion = null;

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'due_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
            'sequence' => AsSequence::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Task $task): void {
            $tenant = Filament::getTenant();

            if (blank($task->team_id) && $tenant instanceof Team) {
                $task->team_id = $tenant->getKey();
            }

            if (blank($task->team_id)) {
                throw ValidationException::withMessages([
                    'team_id' => __('Choose a team.'),
                ]);
            }

            $task->summary = trim((string) $task->summary);
            $task->description = filled($task->description) ? trim((string) $task->description) : null;

            $team = Team::query()->find($task->team_id);

            if ($team === null) {
                return;
            }

            $venueAssignmentChanging = ! $task->exists
                || $task->isDirty(['venue_id', 'team_id']);

            if ($venueAssignmentChanging && filled($task->venue_id)) {
                $hasCatalogVenue = $team->venues()->whereKey($task->venue_id)->exists();
                $hasPrivateVenue = $task->exists
                    && Venue::query()->onlyPrivate()
                        ->whereKey($task->venue_id)
                        ->where('task_id', $task->getKey())
                        ->exists();

                if (! $hasCatalogVenue && ! $hasPrivateVenue) {
                    throw ValidationException::withMessages([
                        'venue_id' => __('Choose a venue this team has been given.'),
                    ]);
                }
            }

            $task->syncCompletionTimestamps();

            if ($task->exists && $task->isDirty('due_at') && TaskOverdue::rearmsNotice($task->due_at, now())) {
                $task->overdue_notified_at = null;
            }
        });

        static::saved(function (Task $task): void {
            if ($task->wasChanged(['status', 'completed_at']) && ($task->isComplete() || $task->isCancelled())) {
                OverdueTaskNudge::clear($task);
            }
        });

        static::deleting(function (Task $task): void {
            if (
                Venue::query()->onlyPrivate()
                    ->whereKey($task->venue_id)
                    ->where('task_id', $task->getKey())
                    ->exists()
            ) {
                $task->privateVenueIdForDeletion = (string) $task->venue_id;
            }
        });

        static::deleted(function (Task $task): void {
            if ($task->privateVenueIdForDeletion !== null) {
                Venue::query()->withPrivate()->find($task->privateVenueIdForDeletion)?->delete();
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return list<string>
     */
    protected function sequenced(): array
    {
        return [
            'status',
            'due_at',
            'started_at',
            'venue_id',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class)->withoutGlobalScope('catalog');
    }

    /**
     * @return BelongsToMany<Booking, $this, Pivot>
     */
    public function bookings(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class, 'booking_task');
    }

    /**
     * @return HasOne<TaskAttendance, $this>
     */
    public function attendance(): HasOne
    {
        return $this->hasOne(TaskAttendance::class);
    }

    public function assignee(): ?User
    {
        $this->loadMissing('attendance.user');

        return $this->attendance?->user;
    }

    public function isAssignedTo(User $user): bool
    {
        return $this->attendance?->user_id === $user->getKey();
    }

    public function commentTeam(): ?Team
    {
        $this->loadMissing('team');

        return $this->team;
    }

    public function markCalendarChannel(User $user): void
    {
        if (! $this->isAssignedTo($user)) {
            return;
        }

        $this->attendance()->where('user_id', $user->getKey())->update([
            'calendar_imip_at' => now(),
        ]);
        $this->unsetRelation('attendance');
    }

    public function clearCalendarChannel(?User $user = null): void
    {
        $query = $this->attendance();

        if ($user instanceof User) {
            $query->where('user_id', $user->getKey());
        }

        $query->update(['calendar_imip_at' => null]);
        $this->unsetRelation('attendance');
    }

    public function assigneeHasCalendarChannel(): bool
    {
        return $this->attendance?->hasCalendarChannel() ?? false;
    }

    public function bumpSequence(): void
    {
        $this->sequence = ((int) $this->sequence) + 1;
        $this->save();
    }

    /**
     * Keep the sole assignee PARTSTAT aligned with task work status.
     */
    public function syncAssigneePartstatFromTaskStatus(): void
    {
        $attendance = $this->attendance;

        if (! $attendance instanceof TaskAttendance) {
            return;
        }

        $next = match ($this->status) {
            TaskStatus::InProcess => TaskAttendeeStatus::InProcess,
            TaskStatus::Completed => TaskAttendeeStatus::Completed,
            TaskStatus::NeedsAction => $attendance->status === TaskAttendeeStatus::NeedsAction
                ? TaskAttendeeStatus::NeedsAction
                : TaskAttendeeStatus::Accepted,
            TaskStatus::Cancelled => $attendance->status,
        };

        if ($attendance->status === $next) {
            return;
        }

        $attendance->status = $next;
        $attendance->save();
    }

    public function attachBooking(Booking $booking): void
    {
        if ($booking->team_id !== $this->team_id) {
            throw ValidationException::withMessages([
                'booking_id' => __('Choose a booking on the same team.'),
            ]);
        }

        $this->bookings()->syncWithoutDetaching([$booking->getKey()]);
    }

    public function detachBooking(Booking $booking): void
    {
        $this->bookings()->detach($booking->getKey());
    }

    /**
     * @return Attribute<?Location, never>
     */
    protected function location(): Attribute
    {
        return Attribute::make(
            get: fn (): ?Location => $this->venue?->location,
        );
    }

    /**
     * @return Attribute<?Coords, never>
     */
    protected function coords(): Attribute
    {
        return Attribute::make(
            get: fn (): ?Coords => $this->venue?->coords,
        );
    }

    /**
     * Plain-text notes for ICS and list summaries (markdown stripped).
     */
    public function plainNotes(?int $limit = null): ?string
    {
        if (blank($this->description)) {
            return null;
        }

        $text = Str::of((string) $this->description)
            ->markdown([
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ])
            ->stripTags()
            ->squish()
            ->value();

        if ($text === '') {
            return null;
        }

        return $limit === null ? $text : Str::limit($text, $limit);
    }

    public function isComplete(): bool
    {
        return $this->status === TaskStatus::Completed
            || $this->completed_at !== null;
    }

    public function isCancelled(): bool
    {
        return $this->status === TaskStatus::Cancelled;
    }

    public function isOverdue(): bool
    {
        if ($this->isComplete() || $this->isCancelled() || $this->due_at === null) {
            return false;
        }

        return $this->due_at->isPast();
    }

    public function needsOverdueNotice(): bool
    {
        return TaskOverdue::needsNotice(
            $this->due_at,
            $this->isComplete() || $this->isCancelled(),
            $this->overdue_notified_at,
            now(),
        );
    }

    public function markCompleted(): void
    {
        $this->status = TaskStatus::Completed;
        $this->completed_at ??= now();
        $this->started_at ??= $this->completed_at;
        $this->save();
        $this->syncAssigneePartstatFromTaskStatus();
        $this->notifyAssigneeUpdated(['status']);
    }

    public function markIncomplete(): void
    {
        $this->status = TaskStatus::NeedsAction;
        $this->completed_at = null;
        $this->save();
        $this->syncAssigneePartstatFromTaskStatus();
        $this->notifyAssigneeUpdated(['status']);
    }

    public function markStarted(): void
    {
        $this->status = TaskStatus::InProcess;
        $this->started_at ??= now();
        $this->completed_at = null;
        $this->save();
        $this->syncAssigneePartstatFromTaskStatus();
        $this->notifyAssigneeUpdated(['status']);
    }

    public function markCancelled(): void
    {
        $this->loadMissing('attendance.user');
        $assignee = $this->assignee();
        $hadChannel = $this->assigneeHasCalendarChannel();

        $this->status = TaskStatus::Cancelled;
        $this->save();

        if ($assignee instanceof User && $hadChannel) {
            event(new TaskAssigneeChanged($this, $assignee, cancelled: true));
        }
    }

    public function reopen(): void
    {
        $this->status = TaskStatus::NeedsAction;
        $this->completed_at = null;
        $this->save();
        $this->syncAssigneePartstatFromTaskStatus();
        $this->notifyAssigneeUpdated(['status']);
    }

    /**
     * @param  list<string>  $changes
     */
    public function notifyAssigneeUpdated(array $changes = []): void
    {
        $this->loadMissing('attendance.user');
        $assignee = $this->assignee();

        if (! $assignee instanceof User || $assignee->isSuspended()) {
            return;
        }

        event(new TaskAssigneeChanged($this, $assignee, updateOnly: true, changes: $changes));
    }

    public function toggleCompletion(): void
    {
        if ($this->isComplete() || $this->isCancelled()) {
            $this->reopen();

            return;
        }

        $this->markCompleted();
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [
            TaskStatus::NeedsAction,
            TaskStatus::InProcess,
        ]);
    }

    /**
     * Default ordering for non-table lists. Do not apply as a global scope.
     *
     * @param  Builder<static>  $query
     */
    protected function scopeOrderedForList(Builder $query): void
    {
        $query
            ->orderByRaw('CASE WHEN completed_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('priority')
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
            ->oldest('due_at');
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeForTeam(Builder $query, Team $team): void
    {
        $query->where('team_id', $team->getKey());
    }

    /**
     * Tasks visible to a user across tasks-enabled teams they currently belong to.
     *
     * @param  Builder<static>  $query
     */
    protected function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('team', function (Builder $teams) use ($user): void {
            $teams
                ->where('features->tasks', true)
                ->whereHas(
                    'members',
                    fn (Builder $members): Builder => $members->whereKey($user->getKey()),
                );
        });
    }

    private function syncCompletionTimestamps(): void
    {
        if (! array_key_exists('status', $this->getAttributes())) {
            return;
        }

        if ($this->status === TaskStatus::Completed) {
            $this->completed_at ??= now();
            $this->started_at ??= $this->completed_at;

            return;
        }

        if ($this->status === TaskStatus::Cancelled) {
            return;
        }

        if ($this->status === TaskStatus::InProcess) {
            $this->started_at ??= now();
        }

        $this->completed_at = null;
    }
}
