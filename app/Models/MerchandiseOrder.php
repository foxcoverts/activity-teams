<?php

namespace App\Models;

use App\Enums\MerchandiseOrderPaymentStatus;
use App\Enums\MerchandiseOrderStatus;
use Database\Factories\MerchandiseOrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property MerchandiseOrderStatus $status
 * @property Carbon|null $submitted_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $treasurer_invoice_requested_at
 * @property Carbon|null $declined_at
 * @property Carbon|null $resubmitted_at
 */
class MerchandiseOrder extends Model
{
    /** @use HasFactory<MerchandiseOrderFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'team_id',
        'user_id',
        'status',
        'amending_from',
        'order_discount',
        'amount_due',
        'decline_reason',
        'acceptance_note',
        'submitted_at',
        'cancelled_at',
        'accepted_at',
        'paid_at',
        'treasurer_invoice_requested_at',
        'treasurer_invoice_amount_due',
        'declined_at',
        'resubmitted_at',
        'prior_review_status',
    ];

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
     * @return HasMany<MerchandiseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(MerchandiseOrderLine::class)->orderBy('sort');
    }

    public function scopeForTeam(Builder $query, Team $team): void
    {
        $query->whereBelongsTo($team);
    }

    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->whereBelongsTo($user);
    }

    public function scopeUnpaid(Builder $query): void
    {
        $query->where('status', MerchandiseOrderStatus::Accepted)
            ->where('amount_due', '>', 0)
            ->whereNull('paid_at');
    }

    public function scopePaid(Builder $query): void
    {
        $query->where('status', MerchandiseOrderStatus::Accepted)
            ->whereNotNull('paid_at');
    }

    public function scopeTreasurerInvoiceNeedsUpdate(Builder $query): void
    {
        $query->unpaid()
            ->whereNotNull('treasurer_invoice_requested_at')
            ->whereNotNull('treasurer_invoice_amount_due')
            ->whereColumn('amount_due', '!=', 'treasurer_invoice_amount_due');
    }

    /**
     * Accepted orders with at least one line still needing a backorder (partial OK).
     */
    public function scopeNeedsOrdering(Builder $query): void
    {
        $query->where('status', MerchandiseOrderStatus::Accepted)
            ->whereHas(
                'lines',
                fn (Builder $lines): Builder => $lines
                    ->notFulfilledFromStock()
                    ->where(function (Builder $nested): void {
                        $nested
                            ->whereNull('merchandise_backorder_id')
                            ->orWhereHas(
                                'backorder',
                                fn (Builder $backorders): Builder => $backorders->draft(),
                            );
                    }),
            );
    }

    public function amendingFromStatus(): ?MerchandiseOrderStatus
    {
        if ($this->amending_from === null) {
            return null;
        }

        return MerchandiseOrderStatus::tryFrom((string) $this->amending_from);
    }

    public function priorReviewStatus(): ?MerchandiseOrderStatus
    {
        if ($this->prior_review_status === null) {
            return null;
        }

        return MerchandiseOrderStatus::tryFrom((string) $this->prior_review_status);
    }

    public function isResubmission(): bool
    {
        return $this->status === MerchandiseOrderStatus::Submitted
            && $this->resubmitted_at !== null
            && in_array($this->prior_review_status, [
                MerchandiseOrderStatus::Accepted->value,
                MerchandiseOrderStatus::Declined->value,
            ], true);
    }

    public function allLinesCanBeAmended(): bool
    {
        $this->loadMissing('lines');

        if ($this->lines->isEmpty()) {
            return false;
        }

        return $this->lines->every(
            fn (MerchandiseOrderLine $line): bool => $line->canBeAmended(),
        );
    }

    public function canBeReopenedByMember(): bool
    {
        if (! $this->allLinesCanBeAmended()) {
            return false;
        }

        return match ($this->status) {
            MerchandiseOrderStatus::Submitted, MerchandiseOrderStatus::Declined => true,
            MerchandiseOrderStatus::Accepted => ! $this->isPaid(),
            default => false,
        };
    }

    public function canBeReorderedByMember(): bool
    {
        return in_array($this->status, [
            MerchandiseOrderStatus::Accepted,
            MerchandiseOrderStatus::Cancelled,
        ], true);
    }

    public function canBeCancelledByMember(): bool
    {
        if ($this->status === MerchandiseOrderStatus::Submitted) {
            return true;
        }

        if ($this->status === MerchandiseOrderStatus::Amending
            && $this->amendingFromStatus() === MerchandiseOrderStatus::Submitted
        ) {
            return true;
        }

        if ($this->status === MerchandiseOrderStatus::Accepted
            && ! $this->isPaid()
            && $this->allLinesCanBeAmended()
        ) {
            return true;
        }

        return false;
    }

    public function canBeCancelledByManager(): bool
    {
        if ($this->status === MerchandiseOrderStatus::Submitted) {
            return true;
        }

        if ($this->status === MerchandiseOrderStatus::Amending) {
            return true;
        }

        if ($this->status === MerchandiseOrderStatus::Accepted
            && $this->allLinesCanBeAmended()
        ) {
            return true;
        }

        return false;
    }

    /**
     * @deprecated Use canBeCancelledByMember / canBeCancelledByManager
     */
    public function canBeCancelled(): bool
    {
        return $this->canBeCancelledByMember();
    }

    public function canBeReviewed(): bool
    {
        return $this->status === MerchandiseOrderStatus::Submitted;
    }

    public function canBeRestoredForReviewByManager(): bool
    {
        return $this->status === MerchandiseOrderStatus::Declined
            && $this->allLinesCanBeAmended();
    }

    public function treasurerInvoiceNeedsUpdate(): bool
    {
        if ($this->treasurer_invoice_requested_at === null || $this->treasurer_invoice_amount_due === null) {
            return false;
        }

        return round((float) $this->amount_due, 2) !== round((float) $this->treasurer_invoice_amount_due, 2);
    }

    public function paymentStatus(): MerchandiseOrderPaymentStatus
    {
        if ($this->paid_at !== null) {
            return MerchandiseOrderPaymentStatus::Paid;
        }

        if (
            $this->status === MerchandiseOrderStatus::Accepted
            && (float) $this->amount_due > 0
        ) {
            return MerchandiseOrderPaymentStatus::Unpaid;
        }

        return MerchandiseOrderPaymentStatus::None;
    }

    public function isPaid(): bool
    {
        return $this->paymentStatus() === MerchandiseOrderPaymentStatus::Paid;
    }

    public function isUnpaid(): bool
    {
        return $this->paymentStatus() === MerchandiseOrderPaymentStatus::Unpaid;
    }

    public function itemsSubtotal(): float
    {
        return round((float) $this->lines->sum(
            fn (MerchandiseOrderLine $line): float => $line->lineTotal(),
        ), 2);
    }

    /**
     * VAT already included in plus-VAT line totals (informational — not added
     * again on top of {@see total()}).
     */
    public function vatTotal(): float
    {
        return round((float) $this->lines->sum(
            fn (MerchandiseOrderLine $line): float => $line->vatAmount(),
        ), 2);
    }

    public function hasVat(): bool
    {
        return $this->lines->contains(
            fn (MerchandiseOrderLine $line): bool => $line->vatTreatment()->includesVat(),
        );
    }

    public function total(): float
    {
        return max(0, round(
            $this->itemsSubtotal() - (float) $this->order_discount,
            2,
        ));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MerchandiseOrderStatus::class,
            'order_discount' => 'decimal:2',
            'amount_due' => 'decimal:2',
            'submitted_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'accepted_at' => 'datetime',
            'paid_at' => 'datetime',
            'treasurer_invoice_requested_at' => 'datetime',
            'treasurer_invoice_amount_due' => 'decimal:2',
            'declined_at' => 'datetime',
            'resubmitted_at' => 'datetime',
        ];
    }
}
