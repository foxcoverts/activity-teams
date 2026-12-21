<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $lock_id
 * @property string $activity_id
 * @property string $venue_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, \Spatie\Activitylog\Models\Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read Activity|null $activity
 * @property-read Lock $lock
 * @property-read Venue|null $venue
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LockRequirement newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LockRequirement newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LockRequirement query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'id',
    'lock_id',
    'activity_id',
    'venue_id',
    'created_at',
    'updated_at',
])]
class LockRequirement extends Model
{
    use HasUlids;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /**
     * @return BelongsTo<Lock, $this>
     */
    public function lock(): BelongsTo
    {
        return $this->belongsTo(Lock::class);
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function summary(): string
    {
        $this->loadMissing('activity', 'venue');

        return __(':activity at :venue', [
            'activity' => $this->activity?->name,
            'venue' => $this->venue?->name,
        ]);
    }
}
