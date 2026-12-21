<?php

namespace App\Models;

use App\Enums\MerchandiseAvailability;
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
    'title',
    'description',
    'availability',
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
     * @return HasMany<MerchandiseItemVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(MerchandiseItemVariant::class)->orderBy('sort')->orderBy('label');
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'availability' => MerchandiseAvailability::class,
        ];
    }
}
