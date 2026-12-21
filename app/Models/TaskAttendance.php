<?php

namespace App\Models;

use App\Enums\TaskAttendeeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $task_id
 * @property string $user_id
 * @property TaskAttendeeStatus $status
 * @property string|null $comment
 * @property string|null $token
 * @property Carbon|null $calendar_imip_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Task|null $task
 * @property-read User|null $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TaskAttendance newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TaskAttendance newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TaskAttendance query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'task_id',
    'user_id',
    'status',
    'comment',
    'token',
    'calendar_imip_at',
])]
#[Table(name: 'task_user', key: 'task_id', keyType: 'string')]
#[WithoutIncrementing]
class TaskAttendance extends Model
{
    protected $attributes = [
        'status' => TaskAttendeeStatus::NeedsAction->value,
        'comment' => null,
    ];

    protected static function booted(): void
    {
        static::saving(function (TaskAttendance $attendance): void {
            if (blank($attendance->token)) {
                $attendance->token = static::generateToken();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => TaskAttendeeStatus::class,
            'calendar_imip_at' => 'datetime',
        ];
    }

    public function hasCalendarChannel(): bool
    {
        return $this->calendar_imip_at !== null;
    }

    public static function generateToken(): string
    {
        return hash('sha256', sprintf(
            '%s%s%s',
            config('app.token_prefix', ''),
            $tokenEntropy = Str::random(40),
            hash('crc32b', $tokenEntropy)
        ));
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function needsAction(): bool
    {
        return $this->status === TaskAttendeeStatus::NeedsAction;
    }

    public function isDeclined(): bool
    {
        return $this->status === TaskAttendeeStatus::Declined;
    }
}
