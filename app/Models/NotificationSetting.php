<?php

namespace App\Models;

use App\Enums\MailChannel;
use App\Enums\MailGroup;
use Database\Factories\NotificationSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $subject_type
 * @property string $subject_id
 * @property array<array-key, mixed> $preferences
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model|null $subject
 * @property-read User|null $user
 *
 * @method static \Database\Factories\NotificationSettingFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationSetting newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationSetting newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationSetting query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id',
    'subject_type',
    'subject_id',
    'preferences',
])]
class NotificationSetting extends Model
{
    /** @use HasFactory<NotificationSettingFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preferences' => 'array',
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
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function group(): MailGroup
    {
        $subject = $this->subject;

        if ($subject instanceof Booking) {
            return MailGroup::Bookings;
        }

        if ($subject instanceof Task) {
            return MailGroup::Tasks;
        }

        return MailGroup::Bookings;
    }

    public function subjectLabel(): string
    {
        $subject = $this->subject;

        if ($subject instanceof Booking) {
            return $subject->relatedLabel();
        }

        return __('Override');
    }

    public function preference(MailChannel $channel): ?bool
    {
        $value = $this->preferences[$channel->value] ?? null;

        if (! is_bool($value)) {
            return null;
        }

        return $value;
    }
}
