<?php

namespace App\Models;

use Database\Factories\MerchandiseBackorderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $sent_at
 * @property-read int|null $arrived_lines_count
 */
#[Fillable([
    'team_id',
    'merchandise_supplier_id',
    'notes',
    'sent_at',
    'open_draft_key',
])]
class MerchandiseBackorder extends Model
{
    /** @use HasFactory<MerchandiseBackorderFactory> */
    use HasFactory;

    use HasUlids;

    public static function draftKeyFor(Team $team, MerchandiseSupplier $supplier): string
    {
        return $team->getKey().':'.$supplier->getKey();
    }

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
     * @return HasMany<MerchandiseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(MerchandiseOrderLine::class);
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
    protected function scopeDraft(Builder $query): void
    {
        $query->whereNull('sent_at');
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeSent(Builder $query): void
    {
        $query->whereNotNull('sent_at');
    }

    public function isDraft(): bool
    {
        return $this->sent_at === null;
    }

    public function isSent(): bool
    {
        return $this->sent_at !== null;
    }

    public static function draftFor(Team $team, MerchandiseSupplier $supplier): ?self
    {
        return static::query()
            ->whereBelongsTo($team)
            ->whereBelongsTo($supplier, 'supplier')
            ->draft()
            ->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }
}
