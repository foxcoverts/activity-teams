<?php

namespace App\Models;

use App\Enums\NewsPostStatus;
use App\Filament\Teams\Resources\NewsPosts\NewsPostResource;
use App\Jobs\NotifyDueNewsPosts;
use App\Notifications\NewsPublishedNotification;
use App\Support\Slug;
use Database\Factories\NewsPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Override;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $team_id
 * @property string $author_id
 * @property string $title
 * @property string $slug
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $published_at
 * @property Carbon|null $notified_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read User|null $author
 * @property-read Collection<int, User> $members
 * @property-read int|null $members_count
 * @property-read Team|null $team
 *
 * @method static Builder<static>|NewsPost dueForNotification()
 * @method static \Database\Factories\NewsPostFactory factory($count = null, $state = [])
 * @method static Builder<static>|NewsPost forTeam(\App\Models\Team $team)
 * @method static Builder<static>|NewsPost forUser(\App\Models\User $user)
 * @method static Builder<static>|NewsPost live()
 * @method static Builder<static>|NewsPost newModelQuery()
 * @method static Builder<static>|NewsPost newQuery()
 * @method static Builder<static>|NewsPost onlyTrashed()
 * @method static Builder<static>|NewsPost query()
 * @method static Builder<static>|NewsPost withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|NewsPost withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'title',
    'slug',
    'body',
    'team_id',
    'author_id',
    'published_at',
    'notified_at',
])]
#[RouteKey('slug')]
class NewsPost extends Model
{
    use Concerns\PrunesInboxOnDelete;

    /** @use HasFactory<NewsPostFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return parent::casts() + [
            'published_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (NewsPost $newsPost): void {
            if (blank($newsPost->slug) && filled($newsPost->title)) {
                $newsPost->slug = self::uniqueSlugFor($newsPost, Slug::make($newsPost->title));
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
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasManyThrough<User, TeamMembership, $this>
     */
    public function members(): HasManyThrough
    {
        return $this->hasManyThrough(
            User::class,
            TeamMembership::class,
            'team_id', // Foreign key on the TeamMembership table...
            'id',      // Foreign key on the User table...
            'team_id', // Local key on the NewsPost table...
            'user_id'  // Local key on the TeamMembership table...
        )->whereNull('left_at');
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeForTeam(Builder $query, Team $team): void
    {
        $query->whereBelongsTo($team);
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeLive(Builder $query): void
    {
        $query->whereNowOrPast('published_at');
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeForUser(Builder $query, User $user): void
    {
        $query->whereHas('members', function (Builder $query) use ($user): void {
            $query->whereKey($user->getKey());
        });
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeDueForNotification(Builder $query): void
    {
        $query->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereNull('notified_at');
    }

    public function getStatus(): NewsPostStatus
    {
        if (filled($this->deleted_at)) {
            return NewsPostStatus::Deleted;
        }

        if (blank($this->published_at)) {
            return NewsPostStatus::Draft;
        }

        if ($this->published_at > now()) {
            return NewsPostStatus::Scheduled;
        }

        return NewsPostStatus::Published;
    }

    public function isLive(): bool
    {
        return $this->getStatus() === NewsPostStatus::Published;
    }

    public function excerpt(): string
    {
        return Str::of($this->body)
            ->markdown()
            ->stripTags()
            ->squish()
            ->limit(280)
            ->value();
    }

    public function memberUrl(): string
    {
        $this->loadMissing('team');

        return NewsPostResource::getUrl('view', ['record' => $this], panel: 'teams', tenant: $this->team);
    }

    public function publishNow(): void
    {
        $this->forceFill(['published_at' => now()])->save();

        dispatch(new NotifyDueNewsPosts);
    }

    public function scheduleAt(Carbon $publishedAt, bool $confirmPast = false): void
    {
        $publishedAt = $publishedAt->seconds(0);

        if ($publishedAt->lt(now()) && ! $confirmPast) {
            throw new \InvalidArgumentException('Past dates must be confirmed.');
        }

        $values = ['published_at' => $publishedAt];

        if ($publishedAt->lt(now())) {
            $values['notified_at'] = $publishedAt;
        }

        $this->forceFill($values)->save();

        if ($this->notified_at === null) {
            dispatch(new NotifyDueNewsPosts);
        }
    }

    public function unpublish(): void
    {
        $this->forceFill(['published_at' => null])->save();
    }

    public function republish(bool $sendUpdate): void
    {
        $this->forceFill(['published_at' => now()])->save();

        if ($sendUpdate) {
            $this->notifyMembers(force: true);
        }
    }

    public function notifyMembers(bool $force = false): void
    {
        if (! $force && $this->notified_at !== null) {
            return;
        }

        if (! $this->isLive()) {
            return;
        }

        $this->loadMissing('team');

        $members = $this->team->members()
            ->where('users.suspended', false)
            ->get();

        Notification::send($members, new NewsPublishedNotification($this));

        $this->forceFill(['notified_at' => now()])->save();
    }

    private static function uniqueSlugFor(NewsPost $newsPost, string $base): string
    {
        $slug = $base !== '' ? $base : 'post';
        $suffix = 1;

        while (static::query()
            ->withTrashed()
            ->where('team_id', $newsPost->team_id)
            ->where('slug', $slug)
            ->when($newsPost->exists, fn (Builder $query): Builder => $query->whereKeyNot($newsPost->getKey()))
            ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
