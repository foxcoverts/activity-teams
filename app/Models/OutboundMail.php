<?php

namespace App\Models;

use App\Enums\OutboundMailStatus;
use Database\Factories\OutboundMailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $message_id
 * @property string $recipient
 * @property string|null $user_id
 * @property OutboundMailStatus $status
 * @property string|null $mailable
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, MailBounce> $bounces
 * @property-read int|null $bounces_count
 * @property-read User|null $user
 *
 * @method static \Database\Factories\OutboundMailFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutboundMail newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutboundMail newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OutboundMail query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'message_id',
    'recipient',
    'user_id',
    'status',
    'mailable',
])]
class OutboundMail extends Model
{
    /** @use HasFactory<OutboundMailFactory> */
    use HasFactory;

    use HasUlids;

    protected function casts(): array
    {
        return [
            'status' => OutboundMailStatus::class,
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
     * @return HasMany<MailBounce, $this>
     */
    public function bounces(): HasMany
    {
        return $this->hasMany(MailBounce::class);
    }

    public static function normalizeMessageId(?string $messageId): ?string
    {
        if ($messageId === null) {
            return null;
        }

        $normalized = strtolower(trim($messageId, " \t\n\r\0\x0B<>"));

        return $normalized === '' ? null : $normalized;
    }
}
