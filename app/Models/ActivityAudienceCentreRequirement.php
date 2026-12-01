<?php

namespace App\Models;

use Database\Factories\ActivityAudienceCentreRequirementFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ActivityAudienceCentreRequirement extends Model
{
    /** @use HasFactory<ActivityAudienceCentreRequirementFactory> */
    use HasFactory, HasUlids, LogsActivity;

    protected $fillable = [
        'activity_audience_id',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function activityAudience(): BelongsTo
    {
        return $this->belongsTo(ActivityAudience::class);
    }

    public function qualificationRequirements(): HasMany
    {
        return $this->hasMany(ActivityQualificationRequirement::class)->orderBy('sort');
    }
}
