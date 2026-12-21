<?php

namespace App\Models;

use App\Enums\PersonalDataSection;
use Carbon\CarbonInterface;
use Database\Factories\PersonalDataAcknowledgementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $viewer_id
 * @property string $viewer_name
 * @property string $subject_id
 * @property string $subject_name
 * @property PersonalDataSection $section
 * @property Carbon $acknowledged_at
 * @property string|null $client_event_id Device event id for acknowledgements synced from the offline phone client.
 *
 * @method static Builder<static>|PersonalDataAcknowledgement current()
 * @method static \Database\Factories\PersonalDataAcknowledgementFactory factory($count = null, $state = [])
 * @method static Builder<static>|PersonalDataAcknowledgement newModelQuery()
 * @method static Builder<static>|PersonalDataAcknowledgement newQuery()
 * @method static Builder<static>|PersonalDataAcknowledgement query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'viewer_id',
    'viewer_name',
    'subject_id',
    'subject_name',
    'section',
    'acknowledged_at',
    'client_event_id',
])]
#[WithoutTimestamps]
class PersonalDataAcknowledgement extends Model
{
    /** @use HasFactory<PersonalDataAcknowledgementFactory> */
    use HasFactory;

    use MassPrunable;

    public const VALIDITY_MINUTES = 30;

    public const RETENTION_MONTHS = 6;

    protected function casts(): array
    {
        return [
            'section' => PersonalDataSection::class,
            'acknowledged_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeCurrent(Builder $query): void
    {
        $query->where('acknowledged_at', '>', now()->subMinutes(self::VALIDITY_MINUTES));
    }

    public function expiresAt(): CarbonInterface
    {
        return $this->acknowledged_at->copy()->addMinutes(self::VALIDITY_MINUTES);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQueryWithoutRelationships()->where('acknowledged_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
