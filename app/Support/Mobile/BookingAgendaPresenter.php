<?php

namespace App\Support\Mobile;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\User;
use App\Support\BookingAttendanceBar;
use Illuminate\Support\Collection;

/**
 * JSON shapes for `/m/data/bookings` (and later offline warm / soft refresh).
 */
final class BookingAgendaPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return list<array<string, mixed>>
     */
    public function collection(Collection $bookings): array
    {
        return $bookings
            ->map(fn (Booking $booking): array => $this->one($booking))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function one(Booking $booking): array
    {
        $own = $booking->attendees
            ->firstWhere('id', $this->viewer->getKey())
            ?->attendance
            ?->status;

        $start = localDate($booking->start_at, $booking->timezone);
        $end = localDate($booking->end_at, $booking->timezone);
        $timeLabel = $start->isSameDay($end)
            ? $start->isoFormat('HH:mm').' – '.$end->isoFormat('HH:mm')
            : $start->isoFormat('HH:mm').' – '.$end->isoFormat('ddd D MMM HH:mm');

        $barClasses = BookingAttendanceBar::forViewer($booking, $this->viewer);

        return [
            'id' => $booking->getKey(),
            'title' => $booking->activityTitle(),
            'context' => $booking->contextLabel(),
            'start_at' => $booking->start_at?->toIso8601String(),
            'end_at' => $booking->end_at?->toIso8601String(),
            'timezone' => $booking->timezone,
            'day_key' => $start->toDateString(),
            'day_label' => $start->isoFormat('ddd D MMM'),
            'time_label' => $timeLabel,
            'venue_name' => $booking->venue?->name,
            'team_name' => $booking->team?->name,
            'status' => $booking->status->value,
            'status_label' => $booking->status->getLabel(),
            'is_tentative' => $booking->status === BookingStatus::Tentative,
            'is_lead' => $booking->isLead($this->viewer),
            'attendance' => $own instanceof BookingAttendeeStatus ? $own->value : null,
            'attendance_label' => $own instanceof BookingAttendeeStatus ? $own->getLabel() : null,
            'attendance_bar' => $barClasses[0] ?? null,
            'url' => route('mobile.booking', $booking),
            'filament_url' => BookingResource::viewUrl($booking),
        ];
    }
}
