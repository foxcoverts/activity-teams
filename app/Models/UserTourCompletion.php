<?php

namespace App\Models;

use Database\Factories\UserTourCompletionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $tour_key
 * @property Carbon|null $completed_at
 * @property Carbon|null $skipped_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 *
 * @method static \Database\Factories\UserTourCompletionFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserTourCompletion newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserTourCompletion newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserTourCompletion query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id',
    'tour_key',
    'completed_at',
    'skipped_at',
])]
class UserTourCompletion extends Model
{
    /** @use HasFactory<UserTourCompletionFactory> */
    use HasFactory;

    use HasUlids;

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
            'skipped_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
