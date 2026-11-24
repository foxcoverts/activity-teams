<?php

namespace App\Models;

use App\Enums\MerchandiseAvailability;
use Database\Factories\MerchandiseItemVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property string $merchandise_item_id
 * @property string $label
 * @property numeric $price
 * @property int $stock_quantity
 * @property string $availability
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, IssuedMerchandise> $issuedMerchandise
 * @property-read int|null $issued_merchandise_count
 * @property-read MerchandiseItem $item
 *
 * @method static \Database\Factories\MerchandiseItemVariantFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MerchandiseItemVariant newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MerchandiseItemVariant newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MerchandiseItemVariant query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'merchandise_item_id',
    'label',
    'price',
    'availability',
    'sort',
])]
class MerchandiseItemVariant extends Model
{
    /** @use HasFactory<MerchandiseItemVariantFactory> */
    use HasFactory;

    use HasUlids;

    protected static function booted(): void
    {
        static::deleting(function (MerchandiseItemVariant $variant): void {
            if ($variant->issuedMerchandise()->exists()) {
                throw ValidationException::withMessages([
                    'variants' => __('This variant cannot be deleted because it appears on the issued log. Mothball it instead.'),
                ]);
            }
        });
    }

    /**
     * @return BelongsTo<MerchandiseItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItem::class, 'merchandise_item_id');
    }

    /**
     * @return HasMany<IssuedMerchandise, $this>
     */
    public function issuedMerchandise(): HasMany
    {
        return $this->hasMany(IssuedMerchandise::class);
    }

    public function scopeAvailable(Builder $query): void
    {
        $query->where('availability', MerchandiseAvailability::Available);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'availability' => MerchandiseAvailability::class,
            'sort' => 'integer',
        ];
    }
}
