<?php

namespace App\Models;

use App\Contracts\Commentable;
use App\Enums\CommentVia;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Support\PruneUnreachableInbox;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $commentable_type
 * @property string $commentable_id
 * @property string|null $author_id
 * @property CommentVia $via
 * @property string|null $inbound_mail_id
 * @property string|null $parser_version
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $author
 * @property-read Model $commentable
 * @property-read InboundMail|null $inboundMail
 *
 * @method static \Database\Factories\CommentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Comment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Comment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Comment onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Comment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Comment withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Comment withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'author_id',
    'via',
    'inbound_mail_id',
    'parser_version',
    'body',
])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    use HasUlids;
    use SoftDeletes {
        restore as restoreSoftDelete;
    }

    protected function casts(): array
    {
        return [
            'via' => CommentVia::class,
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    /**
     * @return BelongsTo<InboundMail, $this>
     */
    public function inboundMail(): BelongsTo
    {
        return $this->belongsTo(InboundMail::class);
    }

    public function wasManuallyEdited(): bool
    {
        $created = $this->created_at;
        $updated = $this->updated_at;

        return $created !== null && $updated !== null && $updated->gt($created);
    }

    public function url(): ?string
    {
        $commentable = $this->commentable;

        if ($commentable instanceof Booking) {
            return BookingResource::getUrl('view', ['record' => $commentable], panel: 'teams', tenant: $commentable->team)
                .'?comment='.$this->getKey();
        }

        if ($commentable instanceof Task) {
            return TaskResource::getUrl('view', ['record' => $commentable], panel: 'teams', tenant: $commentable->team)
                .'?comment='.$this->getKey();
        }

        return null;
    }

    public function commentTeam(): ?Team
    {
        $commentable = $this->commentable;

        return $commentable instanceof Commentable ? $commentable->commentTeam() : null;
    }

    protected static function booted(): void
    {
        static::forceDeleted(function (Comment $comment): void {
            PruneUnreachableInbox::forComment($comment);
        });
    }

    public function delete()
    {
        return static::withoutTimestamps(fn () => parent::delete());
    }

    public function restore(): bool
    {
        return static::withoutTimestamps(fn () => $this->restoreSoftDelete());
    }
}
