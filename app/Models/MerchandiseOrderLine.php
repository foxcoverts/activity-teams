<?php

namespace App\Models;

use App\Enums\MerchandiseOrderLineFulfilmentStatus;
use App\Enums\MerchandiseOrderStatus;
use App\Enums\MerchandiseVatTreatment;
use App\Filament\Teams\Pages\MerchandisePicking;
use App\Filament\Teams\Resources\IssuedMerchandises\IssuedMerchandiseResource;
use App\Filament\Teams\Resources\MerchandiseItems\MerchandiseItemResource;
use App\Filament\Teams\Resources\MerchandiseSupplierOrders\MerchandiseSupplierOrderResource;
use App\Support\MerchandiseVat;
use Database\Factories\MerchandiseOrderLineFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchandiseOrderLine extends Model
{
    /** @use HasFactory<MerchandiseOrderLineFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'merchandise_order_id',
        'merchandise_item_id',
        'merchandise_item_variant_id',
        'merchandise_supplier_order_id',
        'arrived_at',
        'item_title',
        'variant_label',
        'unit_price',
        'vat_treatment',
        'approved_unit_price',
        'quantity',
        'handed_over_quantity',
        'personalisation',
        'sort',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(MerchandiseOrder::class, 'merchandise_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItem::class, 'merchandise_item_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MerchandiseItemVariant::class, 'merchandise_item_variant_id');
    }

    public function supplierOrder(): BelongsTo
    {
        return $this->belongsTo(MerchandiseSupplierOrder::class, 'merchandise_supplier_order_id');
    }

    /**
     * Candidate lines for a supplier draft board (checkbox in/out).
     *
     * Includes lines on this supplier's current draft and lines not yet on any
     * supplier order. Excludes lines on sent supplier orders. US-87 will also
     * exclude stock-fulfilled lines via {@see scopeNotFulfilledFromStock()}.
     */
    public function scopeBoardCandidatesForSupplier(Builder $query, Team $team, MerchandiseSupplier $supplier): void
    {
        $draftId = MerchandiseSupplierOrder::draftFor($team, $supplier)?->getKey();

        $query
            ->whereHas(
                'order',
                fn (Builder $orders): Builder => $orders
                    ->whereBelongsTo($team)
                    ->where('status', MerchandiseOrderStatus::Approved),
            )
            ->whereHas(
                'item',
                fn (Builder $items): Builder => $items
                    ->whereBelongsTo($team)
                    ->where('merchandise_supplier_id', $supplier->getKey()),
            )
            ->notFulfilledFromStock()
            ->where(function (Builder $lines) use ($draftId): void {
                $lines->whereNull('merchandise_supplier_order_id');

                if (filled($draftId)) {
                    $lines->orWhere('merchandise_supplier_order_id', $draftId);
                }
            });
    }

    /**
     * Exclude lines that are fully handed over, or fully coverable from cupboard
     * stock and not yet attached to a supplier order (those belong on Picking).
     */
    public function scopeNotFulfilledFromStock(Builder $query): void
    {
        $query
            ->whereColumn('handed_over_quantity', '<', 'quantity')
            ->where(function (Builder $lines): void {
                $lines
                    ->whereNotNull('merchandise_supplier_order_id')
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
     */
    public function scopeReadyToHandOver(Builder $query): void
    {
        $query
            ->whereColumn('handed_over_quantity', '<', 'quantity')
            ->where(function (Builder $lines): void {
                $lines
                    ->whereNotNull('arrived_at')
                    ->orWhere(function (Builder $cupboard): void {
                        $cupboard
                            ->whereNull('merchandise_supplier_order_id')
                            ->whereHas(
                                'variant',
                                fn (Builder $variants): Builder => $variants->where('stock_quantity', '>', 0),
                            );
                    });
            });
    }

    /**
     * Whether this line still belongs on the supplier-order board for ordering.
     */
    public function needsSupplierOrdering(): bool
    {
        if ($this->isFullyHandedOver()) {
            return false;
        }

        if ($this->merchandise_supplier_order_id !== null) {
            return true;
        }

        $this->loadMissing('variant');

        return (int) ($this->variant?->stock_quantity ?? 0) < $this->outstandingQuantity();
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

        if ($this->merchandise_supplier_order_id !== null) {
            return false;
        }

        $this->loadMissing('variant');

        return (int) ($this->variant?->stock_quantity ?? 0) > 0;
    }

    public function isCupboardHandoverPath(): bool
    {
        return ! $this->isArrived();
    }

    public function isOnSentSupplierOrder(): bool
    {
        $this->loadMissing('supplierOrder');

        return $this->supplierOrder instanceof MerchandiseSupplierOrder
            && $this->supplierOrder->isSent();
    }

    public function isArrived(): bool
    {
        return $this->arrived_at !== null;
    }

    /**
     * Fulfilment stage for an approved line (picking / supplier / handed over).
     */
    public function fulfilmentStatus(): MerchandiseOrderLineFulfilmentStatus
    {
        if ($this->isFullyHandedOver()) {
            return MerchandiseOrderLineFulfilmentStatus::HandedOver;
        }

        if ($this->isReadyToHandOver()) {
            return MerchandiseOrderLineFulfilmentStatus::ReadyToPick;
        }

        if ($this->isOnSentSupplierOrder()) {
            return MerchandiseOrderLineFulfilmentStatus::OnOrder;
        }

        return MerchandiseOrderLineFulfilmentStatus::AwaitingOrder;
    }

    /**
     * Manager deep link for the current fulfilment stage, or null when none fits.
     */
    public function fulfilmentStatusUrl(): ?string
    {
        $this->loadMissing(['order', 'item', 'supplierOrder']);

        return match ($this->fulfilmentStatus()) {
            MerchandiseOrderLineFulfilmentStatus::HandedOver => IssuedMerchandiseResource::getUrl('index', [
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
            MerchandiseOrderLineFulfilmentStatus::OnOrder => $this->supplierOrder instanceof MerchandiseSupplierOrder
                ? MerchandiseSupplierOrderResource::getUrl('view', ['record' => $this->supplierOrder])
                : null,
            MerchandiseOrderLineFulfilmentStatus::AwaitingOrder => $this->awaitingOrderUrl(),
        };
    }

    private function awaitingOrderUrl(): ?string
    {
        $supplierId = $this->item?->merchandise_supplier_id;

        if (filled($supplierId)) {
            return MerchandiseSupplierOrderResource::getUrl('index', [
                'supplierId' => $supplierId,
                'orderKey' => $this->merchandise_supplier_order_id ?? 'draft',
            ]);
        }

        if ($this->item instanceof MerchandiseItem) {
            return MerchandiseItemResource::getUrl('view', ['record' => $this->item]);
        }

        return null;
    }

    public function scopeArrived(Builder $query): void
    {
        $query->whereNotNull('arrived_at');
    }

    public function scopeNotArrived(Builder $query): void
    {
        $query->whereNull('arrived_at');
    }

    /**
     * Amend cutoff: lines on a sent supplier order, or with any handover, cannot be amended.
     */
    public function canBeAmended(): bool
    {
        return ! $this->isOnSentSupplierOrder()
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

    public function approvedUnitPrice(): float
    {
        return $this->approved_unit_price !== null
            ? (float) $this->approved_unit_price
            : $this->listUnitPrice();
    }

    public function hasUnitDiscount(): bool
    {
        return round($this->approvedUnitPrice(), 2) < round($this->listUnitPrice(), 2);
    }

    public function unitDiscountAmount(): float
    {
        return max(0, round($this->listUnitPrice() - $this->approvedUnitPrice(), 2));
    }

    public function listLineTotal(): float
    {
        return round($this->listUnitPrice() * $this->quantity, 2);
    }

    public function lineTotal(): float
    {
        return round($this->approvedUnitPrice() * $this->quantity, 2);
    }

    public function vatTreatment(): MerchandiseVatTreatment
    {
        return $this->vat_treatment instanceof MerchandiseVatTreatment
            ? $this->vat_treatment
            : MerchandiseVatTreatment::NoVat;
    }

    /**
     * VAT embedded in the approved (member-facing) line total for Inc VAT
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
            'approved_unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'handed_over_quantity' => 'integer',
            'personalisation' => 'array',
            'sort' => 'integer',
        ];
    }
}
