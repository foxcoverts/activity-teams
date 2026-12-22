<?php

namespace App\Models;

use Database\Factories\MerchandiseItemOptionValueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'merchandise_item_option_axis_id',
    'label',
    'note',
    'sort',
])]
class MerchandiseItemOptionValue extends Model
{
    /** @use HasFactory<MerchandiseItemOptionValueFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return BelongsTo<MerchandiseItemOptionAxis, $this>
     */
    public function axis(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItemOptionAxis::class, 'merchandise_item_option_axis_id');
    }

    /**
     * @return BelongsToMany<MerchandiseItemVariant, $this, MerchandiseItemVariantOption>
     */
    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(
            MerchandiseItemVariant::class,
            MerchandiseItemVariantOption::class,
        )->using(MerchandiseItemVariantOption::class)->withTimestamps();
    }

    /**
     * Label for select options, with optional note in parentheses.
     */
    public static function formatSelectOptionText(string $label, ?string $note = null): string
    {
        if (blank($note)) {
            return $label;
        }

        return $label.' ('.$note.')';
    }

    /**
     * Label for select options, with optional note in parentheses.
     */
    public function selectOptionText(): string
    {
        return static::formatSelectOptionText((string) $this->label, $this->note);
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
