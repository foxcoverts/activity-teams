<?php

namespace App\Models;

use Database\Factories\MerchandiseSupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'team_id',
    'name',
    'notes',
])]
class MerchandiseSupplier extends Model
{
    /** @use HasFactory<MerchandiseSupplierFactory> */
    use HasFactory;

    use HasUlids;

    protected static function booted(): void
    {
        static::deleting(function (MerchandiseSupplier $supplier): void {
            if ($supplier->items()->exists()) {
                throw ValidationException::withMessages([
                    'supplier' => __('This supplier cannot be deleted while catalogue items still use it. Clear the supplier on those items first, or rename it (for example with “(DNU)”).'),
                ]);
            }
        });
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return HasMany<MerchandiseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MerchandiseItem::class);
    }

    /**
     * @return HasMany<MerchandiseBackorder, $this>
     */
    public function backorders(): HasMany
    {
        return $this->hasMany(MerchandiseBackorder::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeForTeam(Builder $query, Team $team): void
    {
        $query->whereBelongsTo($team);
    }
}
