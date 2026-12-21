<?php

namespace App\Models;

use Database\Factories\MailBounceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $outbound_mail_id
 * @property string $provider
 * @property string|null $provider_message_id
 * @property string|null $category
 * @property string|null $action
 * @property string|null $message
 * @property bool $hard
 * @property Carbon $bounced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read OutboundMail $outboundMail
 *
 * @method static \Database\Factories\MailBounceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MailBounce newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MailBounce newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MailBounce query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'outbound_mail_id',
    'provider',
    'provider_message_id',
    'category',
    'action',
    'message',
    'hard',
    'bounced_at',
])]
class MailBounce extends Model
{
    /** @use HasFactory<MailBounceFactory> */
    use HasFactory;

    use HasUlids;

    protected function casts(): array
    {
        return [
            'hard' => 'boolean',
            'bounced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OutboundMail, $this>
     */
    public function outboundMail(): BelongsTo
    {
        return $this->belongsTo(OutboundMail::class);
    }
}
