<?php

namespace App\Models;

use Database\Factories\AudienceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $name
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read Collection<int, ActivityAudience> $activityAudiences
 * @property-read int|null $activity_audiences_count
 * @property-read Collection<int, Booking> $bookings
 * @property-read int|null $bookings_count
 *
 * @method static \Database\Factories\AudienceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Audience newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Audience newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Audience query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'name',
    'description',
])]
class Audience extends Model
{
    /** @use HasFactory<AudienceFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;

    protected static function booted(): void
    {
        static::deleting(function (Audience $audience): void {
            if ($audience->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'name' => __('This audience is used by a booking.'),
                ]);
            }

            $audience->activityAudiences()->get()->each(function (ActivityAudience $pairing): void {
                $pairing->delete();
            });
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /**
     * @return HasMany<ActivityAudience, $this>
     */
    public function activityAudiences(): HasMany
    {
        return $this->hasMany(ActivityAudience::class);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
