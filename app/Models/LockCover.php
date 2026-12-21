<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Validation\ValidationException;

/**
 * @property string $lock_id
 * @property string $covered_lock_id
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LockCover newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LockCover newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LockCover query()
 *
 * @mixin \Eloquent
 */
#[Table(name: 'lock_covers')]
#[WithoutIncrementing]
class LockCover extends Pivot
{
    protected static function booted(): void
    {
        static::creating(function (LockCover $cover): void {
            if ($cover->lock_id === $cover->covered_lock_id) {
                throw ValidationException::withMessages([
                    'covers' => __('This lock cannot open itself.'),
                ]);
            }
        });
    }
}
