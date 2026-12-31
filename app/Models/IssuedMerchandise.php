<?php

namespace App\Models;

use App\Enums\IssuedMerchandiseSource;
use Database\Factories\IssuedMerchandiseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Carbon;

/**
 * @property IssuedMerchandiseSource $source
 * @property-read MerchandiseItem|null $item
 * @property-read Team|null $team
 * @property-read User|null $user
 * @property-read MerchandiseItemVariant|null $variant
 *
 * @method static \Database\Factories\IssuedMerchandiseFactory factory($count = null, $state = [])
 * @method static Builder<static>|IssuedMerchandise forTeam(\App\Models\Team $team)
 * @method static Builder<static>|IssuedMerchandise newModelQuery()
 * @method static Builder<static>|IssuedMerchandise newQuery()
 * @method static Builder<static>|IssuedMerchandise query()
 *
 * @property string $id
 * @property string $team_id
 * @property string $user_id
 * @property string $merchandise_item_variant_id
 * @property Carbon $issued_on
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'user_id',
    'merchandise_item_variant_id',
    'issued_on',
    'note',
    'source',
])]
#[Table(name: 'issued_merchandise')]
class IssuedMerchandise extends Model
{
    /** @use HasFactory<IssuedMerchandiseFactory> */
    use HasFactory;

    use HasUlids;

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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MerchandiseItemVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItemVariant::class, 'merchandise_item_variant_id');
    }

    /**
     * @return HasOneThrough<MerchandiseItem, MerchandiseItemVariant, $this>
     */
    public function item(): HasOneThrough
    {
        return $this->hasOneThrough(
            MerchandiseItem::class,
            MerchandiseItemVariant::class,
            'id',
            'id',
            'merchandise_item_variant_id',
            'merchandise_item_id',
        );
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeForTeam(Builder $query, Team $team): void
    {
        $query->whereBelongsTo($team);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'source' => IssuedMerchandiseSource::class,
        ];
    }
}
