<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Table(name: 'merchandise_item_variant_options')]
class MerchandiseItemVariantOption extends Pivot
{
    use HasUlids;

    /**
     * @return BelongsTo<MerchandiseItemVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItemVariant::class, 'merchandise_item_variant_id');
    }

    /**
     * @return BelongsTo<MerchandiseItemOptionValue, $this>
     */
    public function optionValue(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItemOptionValue::class, 'merchandise_item_option_value_id');
    }
}
