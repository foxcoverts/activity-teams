<?php

namespace App\Models;

use Database\Factories\TeamInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $team_id
 * @property string $user_id
 * @property string $email
 * @property string $token
 * @property Carbon $sent_at
 * @property Carbon $expires_at
 * @property Carbon|null $declined_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $team
 * @property-read User|null $user
 *
 * @method static \Database\Factories\TeamInvitationFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TeamInvitation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TeamInvitation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TeamInvitation query()
 *
 * @mixin \Eloquent
 */
#[UseFactory(TeamInvitationFactory::class)]
#[Fillable([
    'team_id',
    'user_id',
    'email',
    'token',
    'sent_at',
    'expires_at',
    'declined_at',
    'revoked_at',
])]
#[Hidden([
    'token',
])]
class TeamInvitation extends Model
{
    /** @use HasFactory<TeamInvitationFactory> */
    use HasFactory;

    use HasUlids;

    public const VALID_DAYS = 14;

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'declined_at' => 'datetime',
            'revoked_at' => 'datetime',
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
     * The placeholder person this invitation will be claimed for.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSiteInvitation(): bool
    {
        return $this->team_id === null;
    }

    public function siteAccessPhrase(): string
    {
        $this->loadMissing('user');

        $parts = [];

        if ($this->user?->oversight) {
            $parts[] = __('an oversight user');
        }

        if ($this->user?->is_system_admin) {
            $parts[] = __('a system administrator');
        }

        if ($parts === []) {
            return __('a site user');
        }

        if (count($parts) === 1) {
            return $parts[0];
        }

        return $parts[0].' '.__('and').' '.$parts[1];
    }

    public function isDeclined(): bool
    {
        return $this->declined_at !== null;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return ! $this->isDeclined() && ! $this->isRevoked() && ! $this->isExpired();
    }
}
