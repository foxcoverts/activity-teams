<?php

namespace App\Models;

use App\Casts\AsTimezone;
use Carbon\CarbonTimeZone;
use Database\Factories\LogbookEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

/**
 * @property string $id
 * @property string $user_id
 * @property string|null $booking_id
 * @property-read Carbon|null $occurred_on
 * @property-write \DateTimeInterface|string|null $occurred_on
 * @property string|null $start_time
 * @property CarbonTimeZone|null $timezone
 * @property string|null $activity_label
 * @property string|null $venue_name
 * @property string|null $role
 * @property numeric|null $hours
 * @property int|null $participant_count
 * @property string|null $weather
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Booking|null $booking
 * @property-read User|null $user
 *
 * @method static \Database\Factories\LogbookEntryFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LogbookEntry newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LogbookEntry newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LogbookEntry query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'user_id',
    'booking_id',
    'occurred_on',
    'start_time',
    'timezone',
    'activity_label',
    'venue_name',
    'role',
    'hours',
    'participant_count',
    'weather',
    'notes',
])]
class LogbookEntry extends Model
{
    /** @use HasFactory<LogbookEntryFactory> */
    use HasFactory;

    use HasUlids;

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'timezone' => AsTimezone::class,
            'hours' => 'decimal:2',
            'participant_count' => 'integer',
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
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function isLinkedToBooking(): bool
    {
        return $this->booking_id !== null;
    }

    public function applyBookingSnapshot(Booking $booking): void
    {
        $booking->loadMissing(['activity', 'venue']);

        $timezone = $booking->timezone ?? config('app.timezone');
        $start = $booking->start_at?->copy()->timezone($timezone);

        $this->occurred_on = $start?->toDateString();
        $this->start_time = $start?->format('H:i:s');
        $this->timezone = $timezone;
        $this->activity_label = filled($booking->activityTitle())
            ? $booking->activityTitle()
            : null;
        $this->venue_name = $booking->venue?->name;
    }

    public function applyDebriefFields(BookingDebrief $debrief): void
    {
        $this->hours = $debrief->hours;
        $this->participant_count = $debrief->participant_count;
        $this->weather = $debrief->weather?->label();
    }

    public function activityTitle(): string
    {
        if ($this->booking !== null) {
            $title = $this->booking->activityTitle();

            if (filled($title)) {
                return $title;
            }
        }

        return (string) ($this->activity_label ?? '');
    }

    public function venueName(): string
    {
        if ($this->booking?->venue !== null) {
            return (string) $this->booking->venue->name;
        }

        return (string) ($this->venue_name ?? '');
    }

    public function sessionTimezone(): string
    {
        if ($this->booking?->timezone !== null) {
            return (string) $this->booking->timezone;
        }

        if ($this->timezone !== null) {
            return (string) $this->timezone;
        }

        return (string) config('app.timezone');
    }

    public function sessionStart(): ?Carbon
    {
        if ($this->booking?->start_at !== null) {
            return $this->booking->start_at->copy()->timezone($this->sessionTimezone());
        }

        if ($this->occurred_on === null) {
            return null;
        }

        $date = $this->occurred_on->toDateString();
        $time = $this->hasStartTime()
            ? substr((string) $this->start_time, 0, 8)
            : '00:00:00';

        return Date::parse($date.' '.$time, $this->sessionTimezone());
    }

    public function hasStartTime(): bool
    {
        if ($this->booking?->start_at !== null) {
            return true;
        }

        return filled($this->start_time);
    }

    public function scheduleLabel(): string
    {
        $start = $this->sessionStart();

        if (! $start instanceof Carbon) {
            return '—';
        }

        $label = $start->toFormattedDayDateString();

        if (! $this->hasStartTime()) {
            return $label;
        }

        return $label.' '.$start->format('H:i');
    }
}
