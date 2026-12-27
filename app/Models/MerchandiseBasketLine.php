<?php

namespace App\Models;

use App\Enums\MerchandiseLineIssue;
use App\Enums\MerchandiseVatTreatment;
use App\Support\MerchandiseLineAvailability;
use App\Support\MerchandisePersonalisation;
use App\Support\MerchandiseVat;
use Database\Factories\MerchandiseBasketLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<array-key, array{key: string, label: string, value: string, surcharge?: ?string}>|null $personalisation
 */
#[Fillable([
    'team_id',
    'user_id',
    'merchandise_item_id',
    'merchandise_item_variant_id',
    'item_title',
    'variant_label',
    'quantity',
    'personalisation',
])]
class MerchandiseBasketLine extends Model
{
    /** @use HasFactory<MerchandiseBasketLineFactory> */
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
     * @return BelongsTo<MerchandiseItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItem::class, 'merchandise_item_id');
    }

    /**
     * @return BelongsTo<MerchandiseItemVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItemVariant::class, 'merchandise_item_variant_id');
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeForTeamUser(Builder $query, Team $team, User $user): void
    {
        $query->whereBelongsTo($team)->whereBelongsTo($user);
    }

    /**
     * @return list<array{key: string, label: string, value: string, surcharge?: ?string}>
     */
    public function personalisationSnapshot(): array
    {
        $value = $this->personalisation;

        return is_array($value) ? array_values($value) : [];
    }

    public function issue(): ?MerchandiseLineIssue
    {
        return MerchandiseLineAvailability::forBasketLine($this);
    }

    public function displayTitle(): string
    {
        return MerchandiseLineAvailability::displayTitle($this);
    }

    public function displayVariantLabel(): string
    {
        return MerchandiseLineAvailability::displayVariantLabel($this);
    }

    /**
     * Catalogue net/gross unit price (variant + answered personalisation surcharges).
     */
    public function catalogueUnitPrice(): float
    {
        $price = (float) ($this->variant->price ?? 0);
        $surcharge = MerchandisePersonalisation::surchargeTotal($this->personalisationSnapshot());

        return round($price + $surcharge, 2);
    }

    public function vatTreatment(): MerchandiseVatTreatment
    {
        $this->loadMissing('item');

        return $this->item?->vat_treatment instanceof MerchandiseVatTreatment
            ? $this->item->vat_treatment
            : MerchandiseVatTreatment::NoVat;
    }

    /**
     * Member-facing unit price after VAT treatment.
     */
    public function unitPrice(): float
    {
        return MerchandiseVat::memberFacingAmount(
            $this->catalogueUnitPrice(),
            $this->vatTreatment(),
        );
    }

    public function lineTotal(): float
    {
        return round($this->unitPrice() * $this->quantity, 2);
    }

    public function vatAmount(): float
    {
        if (! $this->vatTreatment()->includesVat()) {
            return 0.0;
        }

        return MerchandiseVat::includedInGross($this->lineTotal());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'personalisation' => 'array',
        ];
    }
}
