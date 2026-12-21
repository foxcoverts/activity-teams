<?php

namespace App\Models;

use Database\Factories\ActivityAudienceCentreRequirementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $activity_audience_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read ActivityAudience $activityAudience
 * @property-read Collection<int, ActivityQualificationRequirement> $qualificationRequirements
 * @property-read int|null $qualification_requirements_count
 *
 * @method static \Database\Factories\ActivityAudienceCentreRequirementFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAudienceCentreRequirement newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAudienceCentreRequirement newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAudienceCentreRequirement query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'activity_audience_id',
])]
class ActivityAudienceCentreRequirement extends Model
{
    /** @use HasFactory<ActivityAudienceCentreRequirementFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /**
     * @return BelongsTo<ActivityAudience, $this>
     */
    public function activityAudience(): BelongsTo
    {
        return $this->belongsTo(ActivityAudience::class);
    }

    /**
     * @return HasMany<ActivityQualificationRequirement, $this>
     */
    public function qualificationRequirements(): HasMany
    {
        return $this->hasMany(ActivityQualificationRequirement::class)->orderBy('sort');
    }
}
