<?php

namespace App\Models;

use App\Enums\MembershipRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $team_id
 * @property string $user_id
 * @property MembershipRole $role
 * @property Carbon|null $left_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $team
 * @property-read User|null $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TeamMembership newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TeamMembership newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TeamMembership query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'user_id',
    'role',
    'left_at',
])]
#[Table(name: 'team_user')]
class TeamMembership extends Pivot
{
    use HasUlids;

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'role' => MembershipRole::class,
            'left_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function isCurrent(): bool
    {
        return $this->left_at === null;
    }
}
