<?php

namespace App\Models;

use App\Enums\ScheduleNudgeTier;
use App\Enums\TentativeTriage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $booking_id
 * @property TentativeTriage $triage
 * @property ScheduleNudgeTier|null $nudge_tier
 * @property Carbon $notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Booking $booking
 * @property-read User|null $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ManagerAttentionNotification newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ManagerAttentionNotification newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ManagerAttentionNotification query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id',
    'booking_id',
    'triage',
    'nudge_tier',
    'notified_at',
])]
class ManagerAttentionNotification extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'triage' => TentativeTriage::class,
            'nudge_tier' => ScheduleNudgeTier::class,
            'notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
