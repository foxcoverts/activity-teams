<?php

namespace App\Models;

use App\Enums\MerchandiseAvailability;
use Database\Factories\MerchandiseItemVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property string $merchandise_item_id
 * @property string $label
 * @property numeric $price
 * @property int $stock_quantity
 * @property MerchandiseAvailability $availability
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EloquentCollection<int, MerchandiseHistory> $merchandiseHistories
 * @property-read int|null $merchandise_histories_count
 * @property-read MerchandiseItem|null $item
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
    'stock_quantity',
    'availability',
    'sort',
])]
class MerchandiseItemVariant extends Model
{
    /** @use HasFactory<MerchandiseItemVariantFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'stock_quantity' => 0,
    ];

    protected static function booted(): void
    {
        static::deleting(function (MerchandiseItemVariant $variant): void {
            if ($variant->merchandiseHistories()->exists()) {
                throw ValidationException::withMessages([
                    'variants' => __('This variant cannot be deleted because it appears in order history. Mothball it instead.'),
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
     * @return BelongsToMany<MerchandiseItemOptionValue, $this, MerchandiseItemVariantOption>
     */
    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(
            MerchandiseItemOptionValue::class,
            MerchandiseItemVariantOption::class,
        )->using(MerchandiseItemVariantOption::class)->withTimestamps();
    }

    /**
     * @return HasMany<MerchandiseHistory, $this>
     */
    public function merchandiseHistories(): HasMany
    {
        return $this->hasMany(MerchandiseHistory::class);
    }

    /**
     * Build a display label from option values in axis order.
     *
     * @param  Collection<int, MerchandiseItemOptionValue>|list<MerchandiseItemOptionValue>  $values
     * @param  Collection<int, MerchandiseItemOptionAxis>|list<MerchandiseItemOptionAxis>|null  $axes
     */
    public static function composeLabelFromOptionValues(Collection|array $values, Collection|array|null $axes = null): string
    {
        $valueCollection = collect(
            $values instanceof Collection ? $values->all() : $values,
        )->values();

        if ($valueCollection->isEmpty()) {
            return '';
        }

        $valueCollection->each(function (mixed $value): void {
            if ($value instanceof MerchandiseItemOptionValue) {
                $value->loadMissing('axis');
            }
        });

        if ($axes !== null) {
            $axisOrder = collect($axes instanceof Collection ? $axes->all() : $axes)
                ->sortBy(fn (MerchandiseItemOptionAxis $axis): int => $axis->sort)
                ->values()
                ->mapWithKeys(fn (MerchandiseItemOptionAxis $axis, int $index): array => [(string) $axis->getKey() => $index]);

            $valueCollection = $valueCollection->sortBy(
                fn (MerchandiseItemOptionValue $value): int => $axisOrder->get((string) $value->merchandise_item_option_axis_id, PHP_INT_MAX),
            )->values();
        } else {
            $valueCollection = $valueCollection
                ->sortBy(fn (MerchandiseItemOptionValue $value): array => [
                    $value->axis?->sort ?? PHP_INT_MAX,
                    $value->sort,
                ])
                ->values();
        }

        return $valueCollection
            ->map(fn (MerchandiseItemOptionValue $value): string => $value->label)
            ->filter()
            ->implode(' · ');
    }

    /**
     * @param  Collection<int, MerchandiseItemOptionAxis>|null  $axes
     */
    public function syncComposedLabel(?Collection $axes = null): void
    {
        $this->loadMissing('optionValues.axis');

        $label = static::composeLabelFromOptionValues($this->optionValues, $axes ?? $this->item?->optionAxes);

        if ($label !== '') {
            $this->label = $label;
        }
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeAvailable(Builder $query): void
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
            'stock_quantity' => 'integer',
            'availability' => MerchandiseAvailability::class,
            'sort' => 'integer',
        ];
    }
}
