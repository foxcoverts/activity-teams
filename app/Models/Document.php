<?php

namespace App\Models;

use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Override;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $team_id
 * @property string|null $uploader_id
 * @property string $title
 * @property string|null $notes
 * @property string $file_path
 * @property string $file_name
 * @property int $file_size
 * @property string $file_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, Activity> $activitiesAsSubject
 * @property-read int|null $activities_as_subject_count
 * @property-read Team|null $team
 * @property-read User|null $uploader
 *
 * @method static \Database\Factories\DocumentFactory factory($count = null, $state = [])
 * @method static Builder<static>|Document forTeam(\App\Models\Team $team)
 * @method static Builder<static>|Document forUser(\App\Models\User $user)
 * @method static Builder<static>|Document newModelQuery()
 * @method static Builder<static>|Document newQuery()
 * @method static Builder<static>|Document onlyTrashed()
 * @method static Builder<static>|Document query()
 * @method static Builder<static>|Document withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|Document withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'title',
    'notes',
    'team_id',
    'uploader_id',
    'file_path',
    'file_name',
    'file_size',
    'file_type',
])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    use HasUlids;
    use LogsActivity;
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (Document $document): void {
            if ($document->isDirty('file_path') && filled($document->file_path)) {
                $document->fillFileMetadata();
            }
        });

        static::updating(function (Document $document): void {
            if (! $document->isDirty('file_path')) {
                return;
            }

            $previous = $document->getOriginal('file_path');

            if (filled($previous) && $previous !== $document->file_path) {
                Storage::disk('local')->delete($previous);
            }
        });

        static::forceDeleted(function (Document $document): void {
            if (filled($document->file_path)) {
                Storage::disk('local')->delete($document->file_path);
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
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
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
    protected function scopeForUser(Builder $query, User $user): void
    {
        $teamIds = $user->teams()->pluck('teams.id');

        $query->whereIn('team_id', $teamIds);
    }

    public function fillFileMetadata(): void
    {
        $disk = Storage::disk('local');

        $this->file_size = $disk->size($this->file_path);
        $this->file_type = $disk->mimeType($this->file_path) ?: 'application/octet-stream';
    }

    public static function downloadNameFromOriginal(string $originalName): string
    {
        return (string) preg_replace('/[^\w\-. ]+/', '', $originalName);
    }

    public static function titleFromOriginal(string $originalName): string
    {
        return (string) preg_replace('/\..+$/', '', $originalName);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return parent::casts() + [
            'file_size' => 'integer',
        ];
    }
}
