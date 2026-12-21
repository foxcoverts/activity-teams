<?php

namespace App\Models;

use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $name
 * @property string|null $description
 * @property bool $requires_activity_label
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, \Spatie\Activitylog\Models\Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read Collection<int, ActivityAudience> $activityAudiences
 * @property-read int|null $activity_audiences_count
 * @property-read Collection<int, Audience> $audiences
 * @property-read int|null $audiences_count
 * @property-read Collection<int, Booking> $bookings
 * @property-read int|null $bookings_count
 * @property-read Collection<int, EquipmentSet> $equipmentSets
 * @property-read int|null $equipment_sets_count
 * @property-read Collection<int, Team> $teams
 * @property-read int|null $teams_count
 *
 * @method static \Database\Factories\ActivityFactory factory($count = null, $state = [])
 * @method static Builder<static>|Activity newModelQuery()
 * @method static Builder<static>|Activity newQuery()
 * @method static Builder<static>|Activity query()
 * @method static Builder<static>|Activity withAudiences()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'name',
    'description',
    'requires_activity_label',
])]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;

    protected $attributes = [
        'requires_activity_label' => false,
    ];

    protected function casts(): array
    {
        return [
            'requires_activity_label' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Activity $activity): void {
            $activity->teams()
                ->where('teams.default_activity_id', $activity->getKey())
                ->get()
                ->each(fn (Team $team) => $team->removeActivity($activity));
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /**
     * @return BelongsToMany<Team, $this, Pivot>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)
            ->withPivot('default_audience_id')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return BelongsToMany<EquipmentSet, $this, Pivot>
     */
    public function equipmentSets(): BelongsToMany
    {
        return $this->belongsToMany(EquipmentSet::class);
    }

    /**
     * @return HasMany<ActivityAudience, $this>
     */
    public function activityAudiences(): HasMany
    {
        return $this->hasMany(ActivityAudience::class);
    }

    /**
     * @return HasManyThrough<Audience, ActivityAudience, $this>
     */
    public function audiences(): HasManyThrough
    {
        return $this->hasManyThrough(
            Audience::class,
            ActivityAudience::class,
            'activity_id', // Foreign key on the activity_audiences table...
            'id', // Foreign key on the audiences table...
            'id', // Local key on the activities table...
            'audience_id' // Local key on the activity_audiences table...
        );
    }

    public function hasAudiences(): bool
    {
        if ($this->relationLoaded('activityAudiences')) {
            return $this->activityAudiences->isNotEmpty();
        }

        return $this->activityAudiences()->exists();
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeWithAudiences(Builder $query): void
    {
        $query->whereHas('activityAudiences');
    }
}
