<?php

namespace App\Models;

use App\Enums\BrandColor;
use App\Enums\MembershipRole;
use App\Enums\TeamFeature;
use App\Support\Avatars;
use App\Support\BookingSchedule;
use App\Support\ResolveLastManagerLeavingInbox;
use App\Support\Slug;
use Carbon\CarbonInterface;
use Database\Factories\TeamFactory;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property BrandColor|null $color
 * @property array<array-key, mixed>|null $features
 * @property string|null $mail_from_name
 * @property string|null $mail_from_local
 * @property string $default_booking_start
 * @property int $default_booking_duration Whole minutes
 * @property string|null $treasurer_email
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $default_activity_id
 * @property string|null $default_venue_id
 * @property-read TeamMembership|null $pivot
 * @property-read Collection<int, User> $activeManagers
 * @property-read int|null $active_managers_count
 * @property-read Collection<int, Activity> $activities
 * @property-read int|null $activities_count
 * @property-read Collection<int, Booking> $bookings
 * @property-read int|null $bookings_count
 * @property-read Collection<int, TeamMembership> $currentMemberships
 * @property-read int|null $current_memberships_count
 * @property-read Activity|null $defaultActivity
 * @property-read Venue|null $defaultVenue
 * @property-read Collection<int, Document> $documents
 * @property-read int|null $documents_count
 * @property-read Collection<int, EquipmentSetGroup> $equipmentSetGroups
 * @property-read int|null $equipment_set_groups_count
 * @property-read Collection<int, EquipmentSet> $equipmentSets
 * @property-read int|null $equipment_sets_count
 * @property-read Collection<int, User> $managers
 * @property-read int|null $managers_count
 * @property-read Collection<int, User> $members
 * @property-read int|null $members_count
 * @property-read Collection<int, TeamMembership> $memberships
 * @property-read int|null $memberships_count
 * @property-read Collection<int, MerchandiseHistory> $merchandiseHistories
 * @property-read int|null $merchandise_histories_count
 * @property-read Collection<int, MerchandiseItem> $merchandiseItems
 * @property-read int|null $merchandise_items_count
 * @property-read Collection<int, NewsPost> $newsPosts
 * @property-read int|null $news_posts_count
 * @property-read Collection<int, Task> $tasks
 * @property-read int|null $tasks_count
 * @property-read Collection<int, Venue> $venues
 * @property-read int|null $venues_count
 *
 * @method static \Database\Factories\TeamFactory factory($count = null, $state = [])
 * @method static Builder<static>|Team newModelQuery()
 * @method static Builder<static>|Team newQuery()
 * @method static Builder<static>|Team query()
 * @method static Builder<static>|Team whereFeatureIsEnabled(\App\Enums\TeamFeature $feature)
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'name',
    'slug',
    'color',
    'features',
    'mail_from_name',
    'mail_from_local',
    'default_booking_start',
    'default_booking_duration',
    'treasurer_email',
])]
#[RouteKey('slug')]
class Team extends Model implements HasAvatar
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * Request-local memo for navigation presence helpers.
     *
     * @var array{news?: bool, documents?: bool}
     */
    private array $navigationPresence = [];

    protected function casts(): array
    {
        return [
            'color' => BrandColor::class,
            'features' => 'array',
            'default_booking_duration' => 'integer',
        ];
    }

    /**
     * Default start and duration (whole minutes) for new bookings in this team.
     */
    public function bookingSchedule(): BookingSchedule
    {
        return new BookingSchedule(
            filled($this->default_booking_start) ? (string) $this->default_booking_start : null,
            $this->default_booking_duration,
        );
    }

    public function featureEnabled(TeamFeature $feature): bool
    {
        $value = ($this->features ?? [])[$feature->value] ?? false;

        if (is_array($value)) {
            return ($value['enabled'] ?? false) === true;
        }

        return $value === true;
    }

    public function featureActivatedAt(TeamFeature $feature): ?CarbonInterface
    {
        $value = ($this->features ?? [])[$feature->value] ?? null;

        if (! is_array($value) || blank($value['activated_at'] ?? null)) {
            return null;
        }

        return Date::parse($value['activated_at']);
    }

    public function enableFeature(TeamFeature $feature, ?CarbonInterface $activatedAt = null): void
    {
        $features = $this->features ?? [];

        if ($feature === TeamFeature::Debrief) {
            $features[$feature->value] = [
                'enabled' => true,
                'activated_at' => ($activatedAt ?? now())->toIso8601String(),
            ];
        } else {
            $features[$feature->value] = true;
        }

        $this->features = $features;
    }

    public function disableFeature(TeamFeature $feature): void
    {
        $features = $this->features ?? [];
        $previous = $features[$feature->value] ?? null;

        if ($feature === TeamFeature::Debrief) {
            $features[$feature->value] = [
                'enabled' => false,
                'activated_at' => is_array($previous) ? ($previous['activated_at'] ?? null) : null,
            ];
        } else {
            $features[$feature->value] = false;
        }

        $this->features = $features;
    }

    /**
     * Persist a Debrief toggle from admin forms: refresh activated_at only when turning on.
     *
     * @param  array<string, mixed>  $features
     * @return array<string, mixed>
     */
    public function featuresWithDebriefToggle(array $features, bool $enabled): array
    {
        $wasEnabled = $this->featureEnabled(TeamFeature::Debrief);
        $previous = ($this->features ?? [])[TeamFeature::Debrief->value] ?? null;
        $previousActivatedAt = is_array($previous) ? ($previous['activated_at'] ?? null) : null;

        if ($enabled) {
            $features[TeamFeature::Debrief->value] = [
                'enabled' => true,
                'activated_at' => $wasEnabled && filled($previousActivatedAt)
                    ? $previousActivatedAt
                    : now()->toIso8601String(),
            ];
        } else {
            $features[TeamFeature::Debrief->value] = [
                'enabled' => false,
                'activated_at' => $previousActivatedAt,
            ];
        }

        return $features;
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function whereFeatureIsEnabled(Builder $query, TeamFeature $feature): void
    {
        $key = $feature->value;

        if ($feature === TeamFeature::Debrief) {
            $query->where(function (Builder $inner) use ($key): void {
                $inner
                    ->where('features->'.$key, true)
                    ->orWhere('features->'.$key.'->enabled', true);
            });

            return;
        }

        $query->where('features->'.$key, true);
    }

    protected static function booted(): void
    {
        static::saving(function (Team $team): void {
            if (blank($team->slug) && filled($team->name)) {
                $team->slug = Slug::make($team->name);
            }
        });

        static::saved(function (Team $team): void {
            if ($team->featureEnabled(TeamFeature::Debrief)) {
                EquipmentSetGroup::ensureDefaultFor($team);
            }
        });
    }

    public function brandColor(): BrandColor
    {
        return $this->color ?? BrandColor::fromSeed((string) $this->name);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return Avatars::teamUrl($this, 200);
    }

    /**
     * @return HasMany<TeamMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    /**
     * @return HasMany<TeamMembership, $this>
     */
    public function currentMemberships(): HasMany
    {
        return $this->memberships()->whereNull('left_at');
    }

    /**
     * @return BelongsToMany<User, $this, TeamMembership>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, TeamMembership::class)
            ->withPivot(['id', 'role', 'left_at'])
            ->withTimestamps()
            ->wherePivotNull('left_at')
            ->using(TeamMembership::class);
    }

    /**
     * @return BelongsToMany<User, $this, TeamMembership>
     */
    public function managers(): BelongsToMany
    {
        return $this->members()->wherePivot('role', MembershipRole::Manager->value);
    }

    /**
     * @return BelongsToMany<User, $this, TeamMembership>
     */
    public function activeManagers(): BelongsToMany
    {
        return $this->managers()->where('users.suspended', false);
    }

    /**
     * @return BelongsToMany<Activity, $this, Pivot>
     */
    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class)
            ->withPivot('default_audience_id')
            ->withTimestamps();
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function defaultActivity(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'default_activity_id');
    }

    /**
     * @return BelongsToMany<Venue, $this, Pivot>
     */
    public function venues(): BelongsToMany
    {
        return $this->belongsToMany(Venue::class)->withTimestamps();
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function defaultVenue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'default_venue_id');
    }

    public function addActivity(Activity $activity): void
    {
        if (! $activity->hasAudiences()) {
            throw ValidationException::withMessages([
                'activity_id' => __('Choose an activity that has an audience.'),
            ]);
        }

        $this->addDefaultableRecord($activity, 'activities', 'default_activity_id');
    }

    public function addVenue(Venue $venue): void
    {
        $this->addDefaultableRecord($venue, 'venues', 'default_venue_id');
    }

    public function removeActivity(Activity $activity): void
    {
        $this->removeDefaultableRecord($activity, 'activities', 'default_activity_id');
    }

    public function removeVenue(Venue $venue): void
    {
        $this->removeDefaultableRecord($venue, 'venues', 'default_venue_id');
    }

    public function setDefaultActivity(Activity $activity): void
    {
        $this->setDefaultableRecord($activity, 'activities', 'default_activity_id');
    }

    public function setDefaultVenue(Venue $venue): void
    {
        $this->setDefaultableRecord($venue, 'venues', 'default_venue_id');
    }

    public function defaultAudienceFor(Activity $activity): ?Audience
    {
        $activities = $this->activities();
        $audienceId = $activities->whereKey($activity->getKey())
            ->value($activities->qualifyPivotColumn('default_audience_id'));

        if ($audienceId === null) {
            return null;
        }

        $offered = ActivityAudience::query()
            ->where('activity_id', $activity->getKey())
            ->where('audience_id', $audienceId)
            ->exists();

        if (! $offered) {
            $this->activities()->updateExistingPivot($activity->getKey(), [
                'default_audience_id' => null,
            ]);

            return null;
        }

        return Audience::query()->whereKey($audienceId)->first();
    }

    public function setDefaultAudience(Activity $activity, ?Audience $audience): void
    {
        $this->activities()->whereKey($activity->getKey())->firstOrFail();

        if ($audience instanceof Audience) {
            $offered = ActivityAudience::query()
                ->where('activity_id', $activity->getKey())
                ->where('audience_id', $audience->getKey())
                ->exists();

            if (! $offered) {
                throw ValidationException::withMessages([
                    'default_audience_id' => __('Choose an audience this activity offers.'),
                ]);
            }
        }

        $this->activities()->updateExistingPivot($activity->getKey(), [
            'default_audience_id' => $audience?->getKey(),
        ]);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return HasMany<NewsPost, $this>
     */
    public function newsPosts(): HasMany
    {
        return $this->hasMany(NewsPost::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * Whether the teams News nav should show content for members who cannot create.
     * Published (or past-dated) posts only; managers keep the empty menu via canCreate().
     */
    public function hasNewsForNavigation(): bool
    {
        return $this->navigationPresence['news'] ??= $this->newsPosts()
            ->whereNowOrPast('published_at')
            ->exists();
    }

    /**
     * Whether the teams Documents nav should show content for members who cannot create.
     */
    public function hasDocumentsForNavigation(): bool
    {
        return $this->navigationPresence['documents'] ??= $this->documents()->exists();
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return HasMany<MerchandiseItem, $this>
     */
    public function merchandiseItems(): HasMany
    {
        return $this->hasMany(MerchandiseItem::class);
    }

    /**
     * @return HasMany<MerchandiseSupplier, $this>
     */
    public function merchandiseSuppliers(): HasMany
    {
        return $this->hasMany(MerchandiseSupplier::class);
    }

    /**
     * @return HasMany<MerchandiseBackorder, $this>
     */
    public function merchandiseBackorders(): HasMany
    {
        return $this->hasMany(MerchandiseBackorder::class);
    }

    /**
     * @return HasMany<MerchandiseHistory, $this>
     */
    public function merchandiseHistories(): HasMany
    {
        return $this->hasMany(MerchandiseHistory::class);
    }

    public function hasMerchandiseVariants(): bool
    {
        return MerchandiseItemVariant::query()
            ->whereHas(
                'item',
                fn (Builder $items): Builder => $items->whereBelongsTo($this),
            )
            ->exists();
    }

    /**
     * @return HasMany<EquipmentSet, $this>
     */
    public function equipmentSets(): HasMany
    {
        return $this->hasMany(EquipmentSet::class);
    }

    /**
     * @return HasMany<EquipmentSetGroup, $this>
     */
    public function equipmentSetGroups(): HasMany
    {
        return $this->hasMany(EquipmentSetGroup::class)->orderBy('rank');
    }

    private function addDefaultableRecord(Activity|Venue $record, string $relation, string $defaultAttribute): void
    {
        $defaultId = DB::transaction(function () use ($record, $relation, $defaultAttribute): string {
            $team = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $team->{$relation}()->syncWithoutDetaching([$record->getKey()]);

            if ($team->{$defaultAttribute} === null) {
                $team->{$defaultAttribute} = $record->getKey();
                $team->save();
            }

            return (string) $team->{$defaultAttribute};
        });

        $this->setAttribute($defaultAttribute, $defaultId);
    }

    private function removeDefaultableRecord(Activity|Venue $record, string $relation, string $defaultAttribute): void
    {
        $defaultId = DB::transaction(function () use ($record, $relation, $defaultAttribute): ?string {
            $team = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $team->{$relation}()->detach($record->getKey());

            if ($team->{$defaultAttribute} === $record->getKey()) {
                $table = $record->getTable();
                $team->{$defaultAttribute} = $team->{$relation}()
                    ->orderBy("{$table}.name")
                    ->orderBy("{$table}.id")
                    ->value("{$table}.id");
                $team->save();
            }

            return $team->{$defaultAttribute};
        });

        $this->setAttribute($defaultAttribute, $defaultId);
    }

    private function setDefaultableRecord(Activity|Venue $record, string $relation, string $defaultAttribute): void
    {
        DB::transaction(function () use ($record, $relation, $defaultAttribute): void {
            $team = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $team->{$relation}()->whereKey($record->getKey())->firstOrFail();
            $team->{$defaultAttribute} = $record->getKey();
            $team->save();
        });

        $this->setAttribute($defaultAttribute, $record->getKey());
    }

    public function currentManagerCount(): int
    {
        return $this->managers()->count();
    }

    public function grant(User $user, MembershipRole $role): TeamMembership
    {
        if ($user->trashed()) {
            throw ValidationException::withMessages([
                'role' => User::leftRecordMessage(),
            ]);
        }

        $membership = $this->memberships()->firstOrNew([
            'user_id' => $user->getKey(),
        ]);

        if ($membership->exists && $membership->left_at === null && $membership->role === MembershipRole::Manager && $role !== MembershipRole::Manager) {
            $this->guardLastManager($user);
        }

        $membership->role = $role;
        $membership->left_at = null;
        $membership->save();

        if ($role === MembershipRole::Manager) {
            resolve(ResolveLastManagerLeavingInbox::class)($this);
        }

        return $membership;
    }

    public function recordLeft(User $user): void
    {
        if ($user->trashed()) {
            throw ValidationException::withMessages([
                'role' => User::leftRecordMessage(),
            ]);
        }

        $membership = $this->memberships()
            ->where('user_id', $user->getKey())
            ->whereNull('left_at')
            ->first();

        if ($membership === null) {
            return;
        }

        if ($membership->role === MembershipRole::Manager) {
            $this->guardLastManager($user);
        }

        $membership->left_at = now();
        $membership->save();
    }

    public function isOnlyManager(User $user): bool
    {
        return $this->managers()
            ->where('users.id', $user->getKey())
            ->exists()
            && $this->currentManagerCount() <= 1;
    }

    public static function lastManagerMessage(): string
    {
        return __('Appoint another manager before this one steps down.');
    }

    public function guardLastManager(User $user): void
    {
        if ($this->isOnlyManager($user)) {
            throw ValidationException::withMessages([
                'role' => static::lastManagerMessage(),
            ]);
        }
    }

    public function mailFromName(): string
    {
        return filled($this->mail_from_name) ? (string) $this->mail_from_name : (string) $this->name;
    }

    public function mailFromNameIsThin(): bool
    {
        $words = preg_split('/\s+/u', trim($this->mailFromName()), -1, PREG_SPLIT_NO_EMPTY);

        return ! is_array($words) || count($words) < 2;
    }

    public function defaultMailFromLocal(): string
    {
        if (filled($this->slug)) {
            return 'team+'.$this->slug;
        }

        if (filled($this->name)) {
            $provisional = Slug::make($this->name);

            if (filled($provisional)) {
                return 'team+'.$provisional;
            }
        }

        return 'team';
    }

    public function mailFromLocal(): string
    {
        return filled($this->mail_from_local)
            ? (string) $this->mail_from_local
            : $this->defaultMailFromLocal();
    }

    public function mailFromAddress(): string
    {
        return $this->mailFromLocal().'@'.static::mailFromDomain();
    }

    public static function mailFromDomain(): string
    {
        $address = (string) config('mail.from.address');

        if (! str_contains($address, '@')) {
            return $address;
        }

        return Str::after($address, '@');
    }
}
