<?php

namespace App\Models;

use App\Contracts\Commentable;
use App\Enums\CommentVia;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Support\PruneUnreachableInbox;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'author_id',
        'via',
        'inbound_mail_id',
        'parser_version',
        'body',
    ];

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

    public function restore()
    {
        return static::withoutTimestamps(fn () => parent::restore());
    }
}
