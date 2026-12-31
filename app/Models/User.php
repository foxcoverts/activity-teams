<?php

namespace App\Models;

use App\Casts\AsTimezone;
use App\Enums\AccountRole;
use App\Enums\AccountStatus;
use App\Enums\InvitationStatus;
use App\Enums\MembershipRole;
use App\Enums\PersonalDataSection;
use App\Notifications\AccountSecurityChangedNotification;
use App\Notifications\VerifyEmailAddressNotification;
use App\Support\Avatars;
use App\Support\ManagerAttention;
use App\Support\ResolveEmailBouncedInbox;
use Carbon\CarbonTimeZone;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasDefaultTenant;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use SensitiveParameter;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $name
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $email_bounced_at
 * @property string|null $email_bounce_category
 * @property Carbon|null $privacy_notice_accepted_at
 * @property Carbon|null $profile_confirmed_at
 * @property bool $tours_auto_start
 * @property string|null $password
 * @property string|null $app_authentication_secret
 * @property array<array-key, mixed>|null $app_authentication_recovery_codes
 * @property bool $has_email_authentication
 * @property CarbonTimeZone|null $timezone
 * @property bool $under_18
 * @property bool $suspended
 * @property bool $oversight
 * @property bool $is_system_admin
 * @property string|null $phone
 * @property string|null $emergency_name
 * @property string|null $emergency_phone
 * @property string|null $feed_token
 * @property array<array-key, mixed>|null $mail_preferences
 * @property string|null $mail_preference_token
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read EloquentCollection<int, Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read EloquentCollection<int, Task> $assignedTasks
 * @property-read int|null $assigned_tasks_count
 * @property-read BookingAttendance|null $attendance
 * @property-read EloquentCollection<int, Booking> $bookings
 * @property-read int|null $bookings_count
 * @property-read string $uid
 * @property-read TeamInvitation|null $invitation
 * @property-read EloquentCollection<int, Key> $keys
 * @property-read int|null $keys_count
 * @property-read EloquentCollection<int, Booking> $ledBookings
 * @property-read int|null $led_bookings_count
 * @property-read EloquentCollection<int, LogbookEntry> $logbookEntries
 * @property-read int|null $logbook_entries_count
 * @property-read TeamMembership|null $pivot
 * @property-read EloquentCollection<int, Team> $managedTeams
 * @property-read int|null $managed_teams_count
 * @property-read EloquentCollection<int, TeamMembership> $memberships
 * @property-read int|null $memberships_count
 * @property-read EloquentCollection<int, NotificationSetting> $notificationSettings
 * @property-read int|null $notification_settings_count
 * @property-read DatabaseNotificationCollection<int, InboxNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read EloquentCollection<int, Qualification> $qualifications
 * @property-read int|null $qualifications_count
 * @property-read EloquentCollection<int, TaskAttendance> $taskAttendances
 * @property-read int|null $task_attendances_count
 * @property-read EloquentCollection<int, Team> $teams
 * @property-read int|null $teams_count
 *
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static Builder<static>|User holding(\App\Models\Lock $key)
 * @method static Builder<static>|User newModelQuery()
 * @method static Builder<static>|User newQuery()
 * @method static Builder<static>|User onlyTrashed()
 * @method static Builder<static>|User ordered()
 * @method static Builder<static>|User withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|User withoutTrashed()
 *
 * @phpstan-consistent-constructor
 *
 * @property-read DatabaseNotificationCollection<int, InboxNotification> $readNotifications
 * @property-read int|null $read_notifications_count
 * @property-read DatabaseNotificationCollection<int, InboxNotification> $unreadNotifications
 * @property-read int|null $unread_notifications_count
 *
 * @method static Builder<static>|User query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'name',
    'email',
    'phone',
    'emergency_name',
    'emergency_phone',
    'password',
    'timezone',
    'under_18',
    'suspended',
    'oversight',
    'is_system_admin',
    'feed_token',
    'mail_preferences',
    'privacy_notice_accepted_at',
    'profile_confirmed_at',
    'tours_auto_start',
])]
#[Hidden([
    'password',
    'remember_token',
    'mail_preference_token',
    'app_authentication_secret',
    'app_authentication_recovery_codes',
])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar, HasDefaultTenant, HasEmailAuthentication, HasTenants, MustVerifyEmail
{
    use Concerns\HasUid;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;
    use Notifiable;
    use SoftDeletes;

    protected $attributes = [
        'under_18' => false,
        'suspended' => false,
        'oversight' => false,
        'is_system_admin' => false,
        'privacy_notice_accepted_at' => null,
        'profile_confirmed_at' => null,
        'tours_auto_start' => true,
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
        'has_email_authentication' => false,
        'deleted_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_bounced_at' => 'datetime',
            'privacy_notice_accepted_at' => 'datetime',
            'profile_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'under_18' => 'boolean',
            'suspended' => 'boolean',
            'oversight' => 'boolean',
            'is_system_admin' => 'boolean',
            'tours_auto_start' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'has_email_authentication' => 'boolean',
            'timezone' => AsTimezone::class,
            'mail_preferences' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Mirrors the database constraint: a person without an email address cannot sign in.
        static::saving(function (User $user): void {
            if (blank($user->email)) {
                $user->email = null;
                $user->password = null;
            }
        });

        static::updating(function (User $user): void {
            if ($user->isDirty('email')) {
                $user->email_bounced_at = null;
                $user->email_bounce_category = null;
            }
        });

        static::updated(function (User $user): void {
            if (! $user->trashed() && filled($user->email) && $user->wasChanged(['app_authentication_secret', 'has_email_authentication'])) {
                $user->notify(new AccountSecurityChangedNotification(AccountSecurityChangedNotification::TWO_FACTOR, $user->hasTwoFactor()));
            }

            if ($user->wasChanged(['email_bounced_at', 'email_bounce_category', 'email'])) {
                ManagerAttention::flushForUser($user);

                if (! $user->hasBouncedEmail()) {
                    resolve(ResolveEmailBouncedInbox::class)($user);
                }
            }
        });

        static::deleting(function (User $user): void {
            if (! $user->isForceDeleting()) {
                return;
            }

            $user->qualifications()->get()->each->delete();
        });
    }

    public function hasBouncedEmail(): bool
    {
        return $this->email_bounced_at !== null;
    }

    /**
     * @return MorphMany<InboxNotification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(InboxNotification::class, 'notifiable')->latest();
    }

    /**
     * @return MorphMany<InboxNotification, $this>
     */
    public function readNotifications(): MorphMany
    {
        return $this->notifications()->read();
    }

    /**
     * @return MorphMany<InboxNotification, $this>
     */
    public function unreadNotifications(): MorphMany
    {
        return $this->notifications()->unread();
    }

    /**
     * @return array<string, string>|string|null
     */
    public function routeNotificationForMail(): array|string|null
    {
        return filled($this->email) ? [$this->email => $this->name] : null;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return (string) $this->email;
    }

    /**
     * @return ?array<string>
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  ?array<string>  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }

    public function hasEmailAuthentication(): bool
    {
        return $this->has_email_authentication;
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->has_email_authentication = $condition;
        $this->save();
    }

    public function hasTwoFactor(): bool
    {
        return filled($this->app_authentication_secret) || $this->has_email_authentication;
    }

    public function resetTwoFactor(): void
    {
        $this->forceFill([
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
            'has_email_authentication' => false,
        ])->save();
    }

    public function sendEmailVerificationNotification(): void
    {
        $notification = new VerifyEmailAddressNotification;
        $notification->url = Filament::getPanel('member')->getVerifyEmailUrl($this);

        $this->notify($notification);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['password', 'mail_preference_token', ...PersonalDataSection::protectedAttributes()])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->dontLogIfAttributesChangedOnly(['remember_token', 'password', 'mail_preference_token', ...PersonalDataSection::protectedAttributes()]);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->trashed() || ! $this->isActive() || $this->isSuspended()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->isSystemAdmin() || $this->hasOversight(),
            default => true,
        };
    }

    /**
     * @return EloquentCollection<int, Team>
     */
    public function getTenants(Panel $panel): EloquentCollection
    {
        if ($this->isSuspended()) {
            return new EloquentCollection;
        }

        if ($this->isSystemAdmin()) {
            return Team::query()->orderBy('name')->get();
        }

        if ($panel->getId() === 'teams') {
            return $this->teamsPanelTenants();
        }

        return new EloquentCollection;
    }

    /**
     * Teams the person belongs to, plus teams they have been invited to a booking for,
     * so bookings they attended stay reachable after they leave.
     *
     * @return EloquentCollection<int, Team>
     */
    private function teamsPanelTenants(): EloquentCollection
    {
        if ($this->isSuspended()) {
            return new EloquentCollection;
        }

        return Team::query()
            ->where(function (Builder $teams): void {
                $teams->whereIn('teams.id', $this->teams()->select('teams.id'))
                    ->orWhereIn('teams.id', $this->bookings()->select('bookings.team_id'))
                    ->orWhereIn('teams.id', $this->managedTeams()->select('teams.id'));
            })
            ->orderBy('name')
            ->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if (! $tenant instanceof Team || $this->isSuspended()) {
            return false;
        }

        if ($this->isSystemAdmin()) {
            return true;
        }

        if (Filament::getCurrentPanel()?->getId() === 'teams') {
            return $this->teamsPanelTenants()->contains('id', $tenant->getKey());
        }

        return $this->manages($tenant);
    }

    public function getDefaultTenant(Panel $panel): ?Model
    {
        $tenants = $this->getTenants($panel);
        $remembered = session('tenant_team_id');

        if (filled($remembered)) {
            $match = $tenants->firstWhere('id', $remembered);

            if ($match instanceof Team) {
                return $match;
            }
        }

        // Managed teams take precedence over regular teams
        $managed = $this->managedTeams()->orderBy('name')->first();
        if ($managed instanceof Team && $tenants->contains('id', $managed->getKey())) {
            return $managed;
        }

        // Regular teams come after managed teams
        $team = $this->teams()->orderBy('name')->first();
        if ($team instanceof Team && $tenants->contains('id', $team->getKey())) {
            return $team;
        }

        // If no managed or regular teams are available, fall back to any tenant available
        return $tenants->first();
    }

    /**
     * @return BelongsToMany<Booking, $this, BookingAttendance, 'attendance'>
     */
    public function bookings(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class)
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
     * @return HasMany<LogbookEntry, $this>
     */
    public function logbookEntries(): HasMany
    {
        return $this->hasMany(LogbookEntry::class);
    }

    /**
     * @return BelongsToMany<Task, $this, Pivot, 'attendance'>
     */
    public function assignedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_user')
            ->withTimestamps()
            ->withPivot('comment', 'status', 'token', 'calendar_imip_at')
            ->as('attendance');
    }

    /**
     * @return HasMany<TaskAttendance, $this>
     */
    public function taskAttendances(): HasMany
    {
        return $this->hasMany(TaskAttendance::class);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function ledBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'lead_instructor_id');
    }

    /**
     * @return HasMany<Key, $this>
     */
    public function keys(): HasMany
    {
        return $this->hasMany(Key::class, 'holder_id')->orderBy('name');
    }

    /**
     * @return HasMany<NotificationSetting, $this>
     */
    public function notificationSettings(): HasMany
    {
        return $this->hasMany(NotificationSetting::class);
    }

    public function holdsLock(Lock $key): bool
    {
        return $this->keys()
            ->where(function (Builder $rings) use ($key): void {
                $rings->whereHas('locks', fn (Builder $keys) => $keys->whereKey($key->getKey()))
                    ->orWhereHas('locks.covers', fn (Builder $covered) => $covered->whereKey($key->getKey()));
            })
            ->exists();
    }

    /**
     * @param  Builder<static>  $users
     */
    protected function scopeHolding(Builder $users, Lock $key): void
    {
        $users->whereHas(
            'keys',
            fn (Builder $rings) => $rings->where(function (Builder $rings) use ($key): void {
                $rings->whereHas('locks', fn (Builder $keys) => $keys->whereKey($key->getKey()))
                    ->orWhereHas('locks.covers', fn (Builder $covered) => $covered->whereKey($key->getKey()));
            }),
        );
    }

    /**
     * @param  iterable<int, Lock>  $keys
     * @return list<string>
     */
    public function namesOfOpenedLocks(iterable $keys): array
    {
        $wanted = collect($keys)->values();

        if ($wanted->isEmpty()) {
            return [];
        }

        $this->loadMissing('keys.locks.covers');

        return $wanted
            ->filter(fn (Lock $key): bool => $this->opensLoadedKey($key))
            ->sortBy(fn (Lock $key): string => $key->name)
            ->map(fn (Lock $key): string => $key->name)
            ->values()
            ->all();
    }

    /**
     * @return Builder<Lock>
     */
    public function openedLocks(): Builder
    {
        return $this->openedLocksQuery();
    }

    /**
     * @return Builder<Lock>
     */
    public function openedLocksQuery(?Team $team = null): Builder
    {
        $keys = Lock::query()->openedBy($this)->orderBy('name');

        if ($team instanceof Team) {
            $keys->relevantTo($team);
        }

        return $keys;
    }

    private function opensLoadedKey(Lock $key): bool
    {
        foreach ($this->keys as $ring) {
            foreach ($ring->locks as $held) {
                if ($held->is($key)) {
                    return true;
                }

                if ($held->covers->contains(fn (Lock $covered): bool => $covered->is($key))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return HasMany<Qualification, $this>
     */
    public function qualifications(): HasMany
    {
        return $this->hasMany(Qualification::class);
    }

    /**
     * @return HasOne<TeamInvitation, $this>
     */
    public function invitation(): HasOne
    {
        return $this->hasOne(TeamInvitation::class);
    }

    /**
     * A named person added by a team manager who has not yet taken over the name with an account.
     */
    public function isPlaceholder(): bool
    {
        return blank($this->email) && ! $this->trashed();
    }

    public static function leftRecordMessage(): string
    {
        return __('This person has left. Their record is kept for history and cannot be changed.');
    }

    public function profileConfirmationIsDue(): bool
    {
        if ($this->isPlaceholder() || $this->trashed() || ! $this->isActive()) {
            return false;
        }

        $lastConfirmed = $this->profile_confirmed_at ?? $this->created_at;

        return $lastConfirmed === null || $lastConfirmed->lte(now()->subYear());
    }

    public function hasDeferredProfileConfirmation(): bool
    {
        $deferredOn = session('profile_confirmation_deferred_on');

        if (! is_string($deferredOn)) {
            return false;
        }

        return $deferredOn === now($this->timezoneName())->toDateString();
    }

    public function deferProfileConfirmation(): void
    {
        session(['profile_confirmation_deferred_on' => now($this->timezoneName())->toDateString()]);
    }

    public function timezoneName(): string
    {
        return $this->timezone?->getName() ?? (string) config('app.timezone');
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return Avatars::userUrl($this, 200);
    }

    public function isLastSystemAdmin(): bool
    {
        if (! $this->is_system_admin) {
            return false;
        }

        return ! static::query()
            ->whereKeyNot($this->getKey())
            ->where('is_system_admin', true)
            ->where('suspended', false)
            ->whereNotNull('password')
            ->exists();
    }

    public function invitationStatus(): InvitationStatus
    {
        if (! $this->isPlaceholder()) {
            return InvitationStatus::Active;
        }

        $invitation = $this->invitation;

        return match (true) {
            $invitation === null, $invitation->isRevoked() => InvitationStatus::NotInvited,
            $invitation->isDeclined() => InvitationStatus::Declined,
            $invitation->isExpired() => InvitationStatus::Expired,
            default => InvitationStatus::Invited,
        };
    }

    public function status(): AccountStatus
    {
        if ($this->trashed()) {
            return AccountStatus::Deleted;
        }

        if ($this->isSuspended()) {
            return AccountStatus::Suspended;
        }

        return AccountStatus::from($this->invitationStatus()->value);
    }

    /**
     * @return array<int, AccountRole>
     */
    public function roles(): array
    {
        $roles = [];
        if ($this->isSystemAdmin()) {
            $roles[] = AccountRole::SystemAdmin;
        }
        if ($this->hasOversight()) {
            $roles[] = AccountRole::Oversight;
        }

        return $roles;
    }

    /**
     * @return HasMany<TeamMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    /**
     * @return BelongsToMany<Team, $this, TeamMembership>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, TeamMembership::class)
            ->withPivot(['id', 'role', 'left_at'])
            ->withTimestamps()
            ->wherePivotNull('left_at')
            ->using(TeamMembership::class);
    }

    /**
     * @return BelongsToMany<Team, $this, TeamMembership>
     */
    public function managedTeams(): BelongsToMany
    {
        return $this->teams()->wherePivot('role', MembershipRole::Manager->value);
    }

    public function manages(Team $team): bool
    {
        if ($this->isSuspended()) {
            return false;
        }

        return $this->managedTeams()->whereKey($team->getKey())->exists();
    }

    public function canInviteTo(Team $team): bool
    {
        return $this->isSystemAdmin() || $this->manages($team);
    }

    public function canInviteSiteAccess(): bool
    {
        return $this->isSystemAdmin();
    }

    /**
     * Teams that would have no active (unsuspended) manager if this person were suspended.
     *
     * @return EloquentCollection<int, Team>
     */
    public function teamsLeftWithoutActiveManager(): EloquentCollection
    {
        return $this->managedTeams()->get()->reject(
            fn (Team $team): bool => $team->managers()
                ->where('users.id', '!=', $this->getKey())
                ->where('users.suspended', false)
                ->exists()
        )->values();
    }

    public function isCurrentMemberOf(Team $team): bool
    {
        if ($this->isSuspended()) {
            return false;
        }

        return $this->teams()->whereKey($team->getKey())->exists();
    }

    public function roleOn(Team|string $team): ?MembershipRole
    {
        $teamId = $team instanceof Team ? $team->id : $team;

        $role = $this->relationLoaded('teams')
            ? $this->teams->find($teamId)?->pivot?->role
            : $this->teams()->whereKey($teamId)->first()?->pivot?->role;

        return $role instanceof MembershipRole ? $role : MembershipRole::tryFrom((string) $role);
    }

    public function teamRole(): ?MembershipRole
    {
        $this->loadMissing('teams');

        if ($this->teams->contains(fn (Team $team): bool => $team->pivot->role === MembershipRole::Manager)) {
            return MembershipRole::Manager;
        }

        if ($this->teams->contains(fn (Team $team): bool => $team->pivot->role === MembershipRole::Member)) {
            return MembershipRole::Member;
        }

        if ($this->teams->contains(fn (Team $team): bool => $team->pivot->role === MembershipRole::Parent)) {
            return MembershipRole::Parent;
        }

        return $this->teams->isNotEmpty() ? MembershipRole::Member : null;
    }

    public function isUnder18(): bool
    {
        return (bool) $this->under_18;
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeOrdered(Builder $query): void
    {
        $query->orderBy('name');
    }

    public function hasAcknowledgedPersonalData(self $subject, PersonalDataSection $section): bool
    {
        if ($this->is($subject)) {
            return true;
        }

        return PersonalDataAcknowledgement::query()
            ->current()
            ->where('viewer_id', $this->getKey())
            ->where('subject_id', $subject->getKey())
            ->where('section', $section)
            ->exists();
    }

    public function isActive(): bool
    {
        return filled($this->password);
    }

    public function isSuspended(): bool
    {
        return $this->suspended;
    }

    public function hasOversight(): bool
    {
        return $this->oversight && ! $this->isSuspended();
    }

    public function isSystemAdmin(): bool
    {
        return $this->is_system_admin && ! $this->isSuspended();
    }

    public function ensureFeedToken(): string
    {
        if ($this->exists && ! array_key_exists('feed_token', $this->getAttributes())) {
            $this->refresh();
        }

        if (blank($this->feed_token)) {
            $this->forceFill(['feed_token' => static::generateToken()])->save();
        }

        return $this->feed_token;
    }

    public static function generateToken(): string
    {
        return hash('sha256', sprintf(
            '%s%s%s',
            config('app.token_prefix', ''),
            $tokenEntropy = Str::random(40),
            hash('crc32b', $tokenEntropy)
        ));
    }
}
