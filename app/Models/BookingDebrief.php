<?php

namespace App\Models;

use App\Enums\WeatherCondition;
use Database\Factories\BookingDebriefFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $booking_id
 * @property numeric $hours
 * @property int $participant_count
 * @property WeatherCondition|null $weather
 * @property string|null $notes
 * @property Carbon $completed_at
 * @property string|null $completed_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Booking|null $booking
 * @property-read User|null $completedBy
 * @property-read Collection<int, EquipmentSet> $equipmentSets
 * @property-read int|null $equipment_sets_count
 *
 * @method static \Database\Factories\BookingDebriefFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BookingDebrief newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BookingDebrief newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BookingDebrief query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'booking_id',
    'hours',
    'participant_count',
    'weather',
    'notes',
    'completed_at',
    'completed_by_id',
])]
class BookingDebrief extends Model
{
    /** @use HasFactory<BookingDebriefFactory> */
    use HasFactory;

    use HasUlids;

    protected function casts(): array
    {
        return [
            'hours' => 'decimal:2',
            'participant_count' => 'integer',
            'weather' => WeatherCondition::class,
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_id');
    }

    /**
     * @return BelongsToMany<EquipmentSet, $this, Pivot>
     */
    public function equipmentSets(): BelongsToMany
    {
        return $this->belongsToMany(EquipmentSet::class);
    }

    /**
     * Role of the completer relative to the booking: lead instructor, then manager, then member.
     */
    public function completedByRoleLabel(): ?string
    {
        $this->loadMissing(['completedBy', 'booking.team']);

        $user = $this->completedBy;
        $booking = $this->booking;

        if (! $user instanceof User || ! $booking instanceof Booking) {
            return null;
        }

        if ($booking->isLead($user)) {
            return __('Lead instructor');
        }

        if ($booking->team !== null && $user->manages($booking->team)) {
            return __('Manager');
        }

        return __('Member');
    }
}
