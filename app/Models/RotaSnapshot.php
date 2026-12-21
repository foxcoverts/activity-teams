<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $user_id
 * @property array<array-key, mixed> $entries
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RotaSnapshot newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RotaSnapshot newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RotaSnapshot query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id',
    'entries',
])]
#[WithoutIncrementing]
class RotaSnapshot extends Model
{
    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'entries' => 'array',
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
