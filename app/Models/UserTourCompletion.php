<?php

namespace App\Models;

use Database\Factories\UserTourCompletionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserTourCompletion extends Model
{
    /** @use HasFactory<UserTourCompletionFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'tour_key',
        'completed_at',
        'skipped_at',
    ];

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
