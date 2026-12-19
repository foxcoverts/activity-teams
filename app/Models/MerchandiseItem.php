<?php

namespace App\Models;

use App\Enums\MerchandiseAvailability;
use App\Enums\MerchandiseVatTreatment;
use App\Support\MerchandisePersonalisation;
use Database\Factories\MerchandiseItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $team_id
 * @property string|null $merchandise_supplier_id
 * @property string|null $supplier_code
 * @property string $title
 * @property string|null $description
 * @property string|null $personalisation_fields
 * @property MerchandiseAvailability $availability
 * @property string $vat_treatment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $team
 * @property-read Collection<int, MerchandiseItemVariant> $variants
 * @property-read int|null $variants_count
 *
 * @method static Builder<static>|MerchandiseItem available()
 * @method static \Database\Factories\MerchandiseItemFactory factory($count = null, $state = [])
 * @method static Builder<static>|MerchandiseItem forTeam(\App\Models\Team $team)
 * @method static Builder<static>|MerchandiseItem newModelQuery()
 * @method static Builder<static>|MerchandiseItem newQuery()
 * @method static Builder<static>|MerchandiseItem query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'merchandise_supplier_id',
    'supplier_code',
    'title',
    'description',
    'personalisation_fields',
    'availability',
    'vat_treatment',
])]
class MerchandiseItem extends Model
{
    /** @use HasFactory<MerchandiseItemFactory> */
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
     * @return BelongsTo<MerchandiseSupplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(MerchandiseSupplier::class, 'merchandise_supplier_id');
    }

    /**
     * @return HasMany<MerchandiseItemVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(MerchandiseItemVariant::class)->orderBy('sort')->orderBy('label');
    }

    /**
     * @return HasMany<MerchandiseItemOptionAxis, $this>
     */
    public function optionAxes(): HasMany
    {
        return $this->hasMany(MerchandiseItemOptionAxis::class)->orderBy('sort')->orderBy('name');
    }

    /**
     * @return HasMany<MerchandiseItemImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(MerchandiseItemImage::class)->orderBy('sort');
    }

    public function hasOptionAxes(): bool
    {
        if ($this->relationLoaded('optionAxes')) {
            return $this->optionAxes->isNotEmpty();
        }

        return $this->optionAxes()->exists();
    }

    /**
     * @return list<array{key: string, label: string, required: bool, surcharge: ?string}>
     */
    public function personalisationFieldDefinitions(): array
    {
        return MerchandisePersonalisation::normalizeFields(
            is_array($this->personalisation_fields) ? $this->personalisation_fields : [],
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
     * @param  Builder<static>  $query
     */
    protected function scopeAvailable(Builder $query): void
    {
        $query->where('availability', MerchandiseAvailability::Available);
    }

    public function thumbnailImage(): ?MerchandiseItemImage
    {
        if ($this->relationLoaded('images')) {
            return $this->images->sortBy('sort')->first();
        }

        return $this->images()->orderBy('sort')->first();
    }

    /**
     * Lowest price among available variants, for Shop “from £X” display.
     */
    public function lowestAvailablePrice(): ?string
    {
        /** @var Collection<int, MerchandiseItemVariant> $variants */
        $variants = $this->relationLoaded('variants')
            ? $this->variants
            : $this->variants()->get();

        $prices = $variants
            ->filter(fn (MerchandiseItemVariant $variant): bool => $variant->availability === MerchandiseAvailability::Available)
            ->pluck('price')
            ->filter(fn (mixed $price): bool => $price !== null);

        if ($prices->isEmpty()) {
            return null;
        }

        return (string) $prices->map(fn (mixed $price): float => (float) $price)->min();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'availability' => MerchandiseAvailability::class,
            'vat_treatment' => MerchandiseVatTreatment::class,
            'personalisation_fields' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MerchandiseItem $item): void {
            $item->personalisation_fields = MerchandisePersonalisation::normalizeFields(
                is_array($item->personalisation_fields) ? $item->personalisation_fields : [],
            );
        });
    }
}
