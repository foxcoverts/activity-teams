<?php

namespace App\Models;

use App\Casts\AsBookingAttendeeStatus;
use App\Casts\AsDeclinedSessions;
use App\Enums\BookingAttendeeStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Enums\ScheduleNudgeTier;
use App\Support\DeclinedSessions;
use App\Support\ManagerAttention;
use App\Support\ResolveBookingInvitationInbox;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $booking_id
 * @property string $user_id
 * @property BookingAttendeeStatus|PastBookingAttendeeStatus|null $status
 * @property string|null $comment
 * @property string|null $token
 * @property Carbon|null $calendar_imip_at
 * @property ScheduleNudgeTier|null $invitation_nudge_tier
 * @property Carbon|null $session_reminded_at
 * @property Carbon|null $attendance_confirmed_at
 * @property Carbon|null $logbook_ignored_at
 * @property Carbon|null $logbook_nudged_at
 * @property DeclinedSessions|null $declined_sessions
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Booking|null $booking
 * @property-read User|null $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BookingAttendance newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BookingAttendance newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BookingAttendance query()
 *
 * @mixin \Eloquent
 *
 * @phpstan-consistent-constructor
 */
#[Fillable([
    'status',
    'comment',
    'token',
    'calendar_imip_at',
    'invitation_nudge_tier',
    'session_reminded_at',
    'attendance_confirmed_at',
    'logbook_ignored_at',
    'logbook_nudged_at',
    'declined_sessions',
])]
#[Table(name: 'booking_user')]
#[WithoutIncrementing]
class BookingAttendance extends Pivot
{
    protected $attributes = [
        'status' => BookingAttendeeStatus::NeedsAction->value,
        'comment' => null,
    ];

    protected static function booted(): void
    {
        static::saving(function (BookingAttendance $attendance): void {
            if (blank($attendance->token)) {
                $attendance->token = static::generateToken();
            }

            $attendance->declined_sessions = DeclinedSessions::from($attendance->declined_sessions);
        });

        static::saved(function (BookingAttendance $attendance): void {
            if ($attendance->wasChanged('status')) {
                ManagerAttention::flush($attendance->booking->team_id ?? Booking::query()->whereKey($attendance->booking_id)->value('team_id'));
            }
        });

        static::deleted(function (BookingAttendance $attendance): void {
            ManagerAttention::flush($attendance->booking->team_id ?? Booking::query()->whereKey($attendance->booking_id)->value('team_id'));

            $booking = $attendance->booking ?? Booking::query()->find($attendance->booking_id);
            $attendee = $attendance->user ?? User::query()->find($attendance->user_id);

            if ($booking instanceof Booking && $attendee instanceof User) {
                resolve(ResolveBookingInvitationInbox::class)($booking, $attendee);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => AsBookingAttendeeStatus::class,
            'calendar_imip_at' => 'datetime',
            'invitation_nudge_tier' => ScheduleNudgeTier::class,
            'session_reminded_at' => 'datetime',
            'attendance_confirmed_at' => 'datetime',
            'logbook_ignored_at' => 'datetime',
            'logbook_nudged_at' => 'datetime',
            'declined_sessions' => AsDeclinedSessions::class,
        ];
    }

    public function isAttendanceConfirmed(): bool
    {
        return $this->attendance_confirmed_at !== null;
    }

    public function hasCalendarChannel(): bool
    {
        return $this->calendar_imip_at !== null;
    }

    /**
     * @return array{declined_sessions: DeclinedSessions}
     */
    public function recordDeclinedSession(Booking $booking): array
    {
        return [
            'declined_sessions' => DeclinedSessions::from($this->declined_sessions)->withBooking($booking),
        ];
    }

    public function sessionWasDeclined(Booking $booking): bool
    {
        return DeclinedSessions::from($this->declined_sessions)->containsBooking($booking);
    }

    public function isEligibleForReinvite(Booking $booking): bool
    {
        return $this->isDeclined() && ! $this->sessionWasDeclined($booking);
    }

    public static function build(Booking $booking, User $user): static
    {
        $attendance = new static;
        $attendance->booking()->associate($booking);
        $attendance->user()->associate($user);

        return $attendance;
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
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAccepted(): bool
    {
        return $this->status?->isSame(BookingAttendeeStatus::Accepted) ?? false;
    }

    public function isDeclined(): bool
    {
        return $this->status?->isSame(BookingAttendeeStatus::Declined) ?? false;
    }

    public function isTentative(): bool
    {
        return $this->status?->isSame(BookingAttendeeStatus::Tentative) ?? false;
    }

    public function needsAction(): bool
    {
        return $this->status?->isSame(BookingAttendeeStatus::NeedsAction) ?? false;
    }

    public function isLeadInstructor(): bool
    {
        $leadInstructorId = match (true) {
            $this->relationLoaded('booking') => $this->booking->lead_instructor_id,
            $this->pivotParent instanceof Booking => $this->pivotParent->lead_instructor_id,
            default => $this->booking()->value('lead_instructor_id'),
        };

        return $this->user_id === $leadInstructorId;
    }
}
