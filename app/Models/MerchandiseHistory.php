<?php

namespace App\Models;

use App\Enums\MerchandiseHistorySource;
use Database\Factories\MerchandiseHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/**
 * @property MerchandiseHistorySource $source
 * @property-read MerchandiseItem|null $item
 * @property-read Team|null $team
 * @property-read User|null $user
 * @property-read MerchandiseItemVariant|null $variant
 *
 * @method static \Database\Factories\MerchandiseHistoryFactory factory($count = null, $state = [])
 * @method static Builder<static>|MerchandiseHistory forTeam(\App\Models\Team $team)
 * @method static Builder<static>|MerchandiseHistory newModelQuery()
 * @method static Builder<static>|MerchandiseHistory newQuery()
 * @method static Builder<static>|MerchandiseHistory query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'user_id',
    'merchandise_item_variant_id',
    'merchandise_order_line_id',
    'quantity',
    'issued_on',
    'note',
    'source',
])]
#[Table(name: 'merchandise_histories')]
class MerchandiseHistory extends Model
{
    /** @use HasFactory<MerchandiseHistoryFactory> */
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
     * @return BelongsTo<MerchandiseOrderLine, $this>
     */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(MerchandiseOrderLine::class, 'merchandise_order_line_id');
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
            'quantity' => 'integer',
            'source' => MerchandiseHistorySource::class,
        ];
    }
}
