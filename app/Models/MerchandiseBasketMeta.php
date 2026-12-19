<?php

namespace App\Models;

use Database\Factories\MerchandiseBasketMetaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'team_id',
    'user_id',
    'reopen_merchandise_order_id',
    'basket_nudged_at',
])]
class MerchandiseBasketMeta extends Model
{
    /** @use HasFactory<MerchandiseBasketMetaFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'basket_nudged_at' => 'datetime',
        ];
    }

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
     * @return BelongsTo<MerchandiseOrder, $this>
     */
    public function reopenOrder(): BelongsTo
    {
        return $this->belongsTo(MerchandiseOrder::class, 'reopen_merchandise_order_id');
    }

    public function isReopenBasket(): bool
    {
        return filled($this->reopen_merchandise_order_id);
    }

    public static function forTeamUser(Team $team, User $user): self
    {
        return static::query()->firstOrCreate(
            [
                'team_id' => $team->getKey(),
                'user_id' => $user->getKey(),
            ],
            [
                'reopen_merchandise_order_id' => null,
            ],
        );
    }

    public static function reopenOrderId(Team $team, User $user): ?string
    {
        $id = static::query()
            ->where('team_id', $team->getKey())
            ->where('user_id', $user->getKey())
            ->value('reopen_merchandise_order_id');

        return is_string($id) ? $id : null;
    }

    public static function setReopenOrder(Team $team, User $user, ?MerchandiseOrder $order): self
    {
        $meta = static::forTeamUser($team, $user);
        $meta->update([
            'reopen_merchandise_order_id' => $order?->getKey(),
        ]);

        return $meta->refresh();
    }

    public static function clearReopenOrder(Team $team, User $user): void
    {
        static::query()
            ->where('team_id', $team->getKey())
            ->where('user_id', $user->getKey())
            ->update(['reopen_merchandise_order_id' => null]);
    }

    public function markNudged(?Carbon $at = null): void
    {
        $this->forceFill(['basket_nudged_at' => $at ?? now()])->save();
    }
}
