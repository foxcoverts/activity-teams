<?php

namespace App\Models;

use App\Enums\MerchandiseOrderLineFulfilmentStatus;
use App\Enums\MerchandiseOrderStatus;
use App\Enums\MerchandiseVatTreatment;
use App\Filament\Teams\Pages\MerchandisePicking;
use App\Filament\Teams\Resources\MerchandiseBackorders\MerchandiseBackorderResource;
use App\Filament\Teams\Resources\MerchandiseHistories\MerchandiseHistoryResource;
use App\Filament\Teams\Resources\MerchandiseItems\MerchandiseItemResource;
use App\Support\MerchandiseVat;
use Database\Factories\MerchandiseOrderLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $arrived_at
 * @property MerchandiseVatTreatment|null $vat_treatment
 * @property array<array-key, array{key: string, label: string, value: string, surcharge?: ?string}>|null $personalisation
 */
#[Fillable([
    'merchandise_order_id',
    'merchandise_item_id',
    'merchandise_item_variant_id',
    'merchandise_backorder_id',
    'arrived_at',
    'item_title',
    'variant_label',
    'unit_price',
    'vat_treatment',
    'accepted_unit_price',
    'quantity',
    'handed_over_quantity',
    'personalisation',
    'sort',
])]
class MerchandiseOrderLine extends Model
{
    /** @use HasFactory<MerchandiseOrderLineFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return BelongsTo<MerchandiseOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(MerchandiseOrder::class, 'merchandise_order_id');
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
     * @return BelongsTo<MerchandiseBackorder, $this>
     */
    public function backorder(): BelongsTo
    {
        return $this->belongsTo(MerchandiseBackorder::class, 'merchandise_backorder_id');
    }

    /**
     * Candidate lines for a supplier draft board (checkbox in/out).
     *
     * Includes lines on this supplier's current draft and lines not yet on any
     * supplier order. Excludes lines on sent supplier orders. US-87 will also
     * exclude stock-fulfilled lines via {@see scopeNotFulfilledFromStock()}.
     *
     * @param  Builder<static>  $query
     */
    protected function scopeBoardCandidatesForSupplier(Builder $query, Team $team, MerchandiseSupplier $supplier): void
    {
        $draftId = MerchandiseBackorder::draftFor($team, $supplier)?->getKey();

        $query
            ->whereHas(
                'order',
                fn (Builder $orders): Builder => $orders
                    ->whereBelongsTo($team)
                    ->where('status', MerchandiseOrderStatus::Accepted),
            )
            ->whereHas(
                'item',
                fn (Builder $items): Builder => $items
                    ->whereBelongsTo($team)
                    ->where('merchandise_supplier_id', $supplier->getKey()),
            )
            ->notFulfilledFromStock()
            ->where(function (Builder $lines) use ($draftId): void {
                $lines->whereNull('merchandise_backorder_id');

                if (filled($draftId)) {
                    $lines->orWhere('merchandise_backorder_id', $draftId);
                }
            });
    }

    /**
     * Exclude lines that are fully handed over, or fully coverable from cupboard
     * stock and not yet attached to a supplier order (those belong on Picking).
     *
     * @param  Builder<static>  $query
     */
    protected function scopeNotFulfilledFromStock(Builder $query): void
    {
        $query
            ->whereColumn('handed_over_quantity', '<', 'quantity')
            ->where(function (Builder $lines): void {
                $lines
                    ->whereNotNull('merchandise_backorder_id')
                    ->orWhereHas(
                        'variant',
                        fn (Builder $variants): Builder => $variants->whereRaw(
                            'merchandise_item_variants.stock_quantity < (merchandise_order_lines.quantity - merchandise_order_lines.handed_over_quantity)',
                        ),
                    );
            });
    }

    /**
     * Lines ready for the Picking handover queue.
     *
     * @param  Builder<static>  $query
     */
    protected function scopeReadyToHandOver(Builder $query): void
    {
        $query
            ->whereColumn('handed_over_quantity', '<', 'quantity')
            ->where(function (Builder $lines): void {
                $lines
                    ->whereNotNull('arrived_at')
                    ->orWhere(function (Builder $cupboard): void {
                        $cupboard
                            ->whereNull('merchandise_backorder_id')
                            ->whereHas(
                                'variant',
                                fn (Builder $variants): Builder => $variants->where('stock_quantity', '>', 0),
                            );
                    });
            });
    }

    /**
     * Lines that cannot be fulfilled from cupboard stock and are not yet on a sent backorder.
     *
     * @param  Builder<static>  $query
     */
    protected function scopeNeedsOrdering(Builder $query): void
    {
        $query
            ->notFulfilledFromStock()
            ->where(function (Builder $lines): void {
                $lines
                    ->whereNull('merchandise_backorder_id')
                    ->orWhereHas('backorder', function (Builder $backorders): void {
                        /** @var Builder<MerchandiseBackorder> $backorders */
                        $backorders->draft();
                    });
            });
    }

    /**
     * Lines on a sent backorder that have not arrived yet.
     *
     * @param  Builder<static>  $query
     */
    protected function scopeOnOrder(Builder $query): void
    {
        $query
            ->whereColumn('handed_over_quantity', '<', 'quantity')
            ->whereNull('arrived_at')
            ->whereHas('backorder', function (Builder $backorders): void {
                /** @var Builder<MerchandiseBackorder> $backorders */
                $backorders->sent();
            });
    }

    /**
     * Whether this line still belongs on the backorder board for ordering.
     */
    public function needsOrdering(): bool
    {
        if ($this->isFullyHandedOver()) {
            return false;
        }

        if ($this->merchandise_backorder_id !== null) {
            return true;
        }

        $this->loadMissing('variant');

        return (int) ($this->variant->stock_quantity ?? 0) < $this->outstandingQuantity();
    }

    public function outstandingQuantity(): int
    {
        return max(0, (int) $this->quantity - (int) $this->handed_over_quantity);
    }

    public function isFullyHandedOver(): bool
    {
        return $this->outstandingQuantity() === 0;
    }

    public function isReadyToHandOver(): bool
    {
        if ($this->outstandingQuantity() <= 0) {
            return false;
        }

        if ($this->isArrived()) {
            return true;
        }

        if ($this->merchandise_backorder_id !== null) {
            return false;
        }

        $this->loadMissing('variant');

        return (int) ($this->variant->stock_quantity ?? 0) > 0;
    }

    public function isCupboardHandoverPath(): bool
    {
        return ! $this->isArrived();
    }

    public function isOnSentBackorder(): bool
    {
        $this->loadMissing('backorder');

        return $this->backorder instanceof MerchandiseBackorder
            && $this->backorder->isSent();
    }

    public function isArrived(): bool
    {
        return $this->arrived_at !== null;
    }

    /**
     * Fulfilment stage for an accepted line (picking / supplier / handed over).
     */
    public function fulfilmentStatus(): MerchandiseOrderLineFulfilmentStatus
    {
        if ($this->isFullyHandedOver()) {
            return MerchandiseOrderLineFulfilmentStatus::HandedOver;
        }

        if ($this->isReadyToHandOver()) {
            return MerchandiseOrderLineFulfilmentStatus::ReadyToPick;
        }

        if ($this->isOnSentBackorder()) {
            return MerchandiseOrderLineFulfilmentStatus::OnOrder;
        }

        return MerchandiseOrderLineFulfilmentStatus::AwaitingOrder;
    }

    /**
     * Manager deep link for the current fulfilment stage, or null when none fits.
     */
    public function fulfilmentStatusUrl(): ?string
    {
        $this->loadMissing(['order', 'item', 'backorder']);

        return match ($this->fulfilmentStatus()) {
            MerchandiseOrderLineFulfilmentStatus::HandedOver => MerchandiseHistoryResource::getUrl('index', [
                'filters' => [
                    'user_id' => [
                        'value' => $this->order?->user_id,
                    ],
                ],
            ]),
            MerchandiseOrderLineFulfilmentStatus::ReadyToPick => MerchandisePicking::getUrl([
                'filters' => [
                    'member' => [
                        'value' => $this->order?->user_id,
                    ],
                ],
            ]),
            MerchandiseOrderLineFulfilmentStatus::OnOrder => $this->backorder instanceof MerchandiseBackorder
                ? MerchandiseBackorderResource::getUrl('view', ['record' => $this->backorder])
                : null,
            MerchandiseOrderLineFulfilmentStatus::AwaitingOrder => $this->awaitingOrderUrl(),
        };
    }

    private function awaitingOrderUrl(): ?string
    {
        $supplierId = $this->item?->merchandise_supplier_id;

        if (filled($supplierId)) {
            return MerchandiseBackorderResource::getUrl('index', [
                'supplierId' => $supplierId,
                'orderKey' => $this->merchandise_backorder_id ?? 'draft',
            ]);
        }

        if ($this->item instanceof MerchandiseItem) {
            return MerchandiseItemResource::getUrl('view', ['record' => $this->item]);
        }

        return null;
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeArrived(Builder $query): void
    {
        $query->whereNotNull('arrived_at');
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeNotArrived(Builder $query): void
    {
        $query->whereNull('arrived_at');
    }

    /**
     * Amend cutoff: lines on a sent supplier order, or with any handover, cannot be amended.
     */
    public function canBeAmended(): bool
    {
        return ! $this->isOnSentBackorder()
            && (int) $this->handed_over_quantity === 0;
    }

    /**
     * @return list<array{key: string, label: string, value: string, surcharge?: ?string}>
     */
    public function personalisationSnapshot(): array
    {
        $value = $this->personalisation;

        return is_array($value) ? array_values($value) : [];
    }

    public function listUnitPrice(): float
    {
        return (float) $this->unit_price;
    }

    public function acceptedUnitPrice(): float
    {
        return $this->accepted_unit_price !== null
            ? (float) $this->accepted_unit_price
            : $this->listUnitPrice();
    }

    public function hasUnitDiscount(): bool
    {
        return round($this->acceptedUnitPrice(), 2) < round($this->listUnitPrice(), 2);
    }

    public function unitDiscountAmount(): float
    {
        return max(0, round($this->listUnitPrice() - $this->acceptedUnitPrice(), 2));
    }

    public function listLineTotal(): float
    {
        return round($this->listUnitPrice() * $this->quantity, 2);
    }

    public function lineTotal(): float
    {
        return round($this->acceptedUnitPrice() * $this->quantity, 2);
    }

    public function vatTreatment(): MerchandiseVatTreatment
    {
        return $this->vat_treatment instanceof MerchandiseVatTreatment
            ? $this->vat_treatment
            : MerchandiseVatTreatment::NoVat;
    }

    /**
     * VAT embedded in the accepted (member-facing) line total for Inc VAT
     * and Plus VAT lines.
     */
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
            'arrived_at' => 'datetime',
            'unit_price' => 'decimal:2',
            'vat_treatment' => MerchandiseVatTreatment::class,
            'accepted_unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'handed_over_quantity' => 'integer',
            'personalisation' => 'array',
            'sort' => 'integer',
        ];
    }
}
