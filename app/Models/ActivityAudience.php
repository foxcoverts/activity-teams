<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ActivityAudienceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $activity_id
 * @property string $audience_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EloquentCollection<int, \Spatie\Activitylog\Models\Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read Activity|null $activity
 * @property-read Audience|null $audience
 * @property-read ActivityAudienceCentreRequirement|null $centreRequirement
 * @property-read EloquentCollection<int, ActivityAudienceCentreRequirement> $centreRequirements
 * @property-read int|null $centre_requirements_count
 * @property-read EloquentCollection<int, ActivityQualificationRequirement> $qualificationRequirements
 * @property-read int|null $qualification_requirements_count
 *
 * @method static \Database\Factories\ActivityAudienceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAudience newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAudience newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ActivityAudience query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'activity_id',
    'audience_id',
])]
class ActivityAudience extends Model
{
    /** @use HasFactory<ActivityAudienceFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;

    protected static function booted(): void
    {
        static::deleting(function (ActivityAudience $pairing): void {
            if ($pairing->isUsedByBookings()) {
                throw ValidationException::withMessages([
                    'audience_id' => __('This audience is used by a booking.'),
                ]);
            }

            DB::table('activity_team')
                ->where('activity_id', $pairing->activity_id)
                ->where('default_audience_id', $pairing->audience_id)
                ->update(['default_audience_id' => null]);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /**
     * @return BelongsTo<Audience, $this>
     */
    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    /**
     * @return HasOne<ActivityAudienceCentreRequirement, $this>
     */
    public function centreRequirement(): HasOne
    {
        return $this->hasOne(ActivityAudienceCentreRequirement::class);
    }

    /**
     * @return HasMany<ActivityAudienceCentreRequirement, $this>
     */
    public function centreRequirements(): HasMany
    {
        return $this->hasMany(ActivityAudienceCentreRequirement::class);
    }

    /**
     * Default (non-centre) qualification rows for this pairing.
     *
     * @return HasMany<ActivityQualificationRequirement, $this>
     */
    public function qualificationRequirements(): HasMany
    {
        return $this->hasMany(ActivityQualificationRequirement::class)
            ->whereNull('activity_audience_centre_requirement_id')
            ->orderBy('sort');
    }

    public function isUsedByBookings(): bool
    {
        return Booking::query()
            ->where('activity_id', $this->activity_id)
            ->where('audience_id', $this->audience_id)
            ->exists();
    }

    /**
     * @return Collection<int, ActivityQualificationRequirement>
     */
    public function centreQualificationRequirements(): Collection
    {
        if ($this->relationLoaded('centreRequirement')) {
            $centre = $this->centreRequirement;

            if (! $centre instanceof ActivityAudienceCentreRequirement) {
                return collect();
            }

            if ($centre->relationLoaded('qualificationRequirements')) {
                return $centre->qualificationRequirements;
            }

            return $centre->qualificationRequirements()->get();
        }

        $centre = $this->centreRequirement()->with('qualificationRequirements')->first();

        return $centre->qualificationRequirements ?? collect();
    }

    /**
     * Requirements that count toward “relevant” quals for this booking (defaults, plus centre rows when the venue requires them).
     *
     * @return Collection<int, ActivityQualificationRequirement>
     */
    public function applicableQualificationRequirements(?Booking $booking = null): Collection
    {
        $defaults = $this->relationLoaded('qualificationRequirements')
            ? $this->qualificationRequirements
            : $this->qualificationRequirements()->get();

        if (! $booking instanceof Booking || ! $this->centreRequirementsApply($booking)) {
            return $defaults;
        }

        return $defaults->concat($this->centreQualificationRequirements())->values();
    }

    public function centreRequirementsApply(?Booking $booking): bool
    {
        if (! $booking instanceof Booking) {
            return false;
        }

        $booking->loadMissing('venue');

        if (! ($booking->venue->requires_centre_qualifications ?? false)) {
            return false;
        }

        return $this->centreQualificationRequirements()->isNotEmpty();
    }

    public function requiresQualification(?Booking $booking = null): bool
    {
        if ($this->defaultRequiresQualification()) {
            return true;
        }

        return $this->centreRequirementsApply($booking);
    }

    public function defaultRequiresQualification(): bool
    {
        if ($this->relationLoaded('qualificationRequirements')) {
            return $this->qualificationRequirements->isNotEmpty();
        }

        return $this->qualificationRequirements()->exists();
    }

    public function metBy(User $user, Booking|CarbonInterface|null $asOf = null): bool
    {
        $booking = $asOf instanceof Booking ? $asOf : null;
        $date = $asOf instanceof Booking ? $asOf->qualificationAsOf() : $asOf;

        if (! $this->meetsRequirementSet($this->defaultRequirementCollection(), $user, $date)) {
            return false;
        }

        if (! $this->centreRequirementsApply($booking)) {
            return true;
        }

        return $this->meetsRequirementSet($this->centreQualificationRequirements(), $user, $date);
    }

    /**
     * @return Collection<int, ActivityQualificationRequirement>|EloquentCollection<int, ActivityQualificationRequirement>
     */
    private function defaultRequirementCollection(): Collection|EloquentCollection
    {
        return $this->relationLoaded('qualificationRequirements')
            ? $this->qualificationRequirements
            : $this->qualificationRequirements()->get();
    }

    /**
     * @param  Collection<int, ActivityQualificationRequirement>|EloquentCollection<int, ActivityQualificationRequirement>  $requirements
     */
    private function meetsRequirementSet(Collection|EloquentCollection $requirements, User $user, ?CarbonInterface $date): bool
    {
        if ($requirements->isEmpty()) {
            return true;
        }

        $qualifications = $user->relationLoaded('qualifications')
            ? $user->qualifications
            : $user->qualifications()->get();

        foreach ($requirements as $requirement) {
            foreach ($qualifications as $qualification) {
                if ($requirement->matches($qualification, $date)) {
                    return true;
                }
            }
        }

        return false;
    }
}
