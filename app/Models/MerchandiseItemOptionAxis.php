<?php

namespace App\Models;

use Database\Factories\MerchandiseItemOptionAxisFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'merchandise_item_id',
    'name',
    'sort',
])]
class MerchandiseItemOptionAxis extends Model
{
    /** @use HasFactory<MerchandiseItemOptionAxisFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return BelongsTo<MerchandiseItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItem::class, 'merchandise_item_id');
    }

    /**
     * @return HasMany<MerchandiseItemOptionValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(MerchandiseItemOptionValue::class)->orderBy('sort')->orderBy('label');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }
}
