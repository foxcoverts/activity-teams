<?php

namespace App\Support\Mobile;

use App\Enums\BookingAttendeeStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Support\BookingAttendanceBar;
use App\Support\BookingDayWindow;
use App\Support\Palette;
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
        $window = BookingDayWindow::forBooking($booking);

        return [
            'id' => $booking->getKey(),
            'title' => $booking->activityTitle(),
            'context' => $booking->contextLabel(),
            'start_at' => $booking->start_at?->toIso8601String(),
            'end_at' => $booking->end_at?->toIso8601String(),
            'timezone' => $booking->timezone?->getName(),
            'warm_from' => $window?->warmFrom()->toIso8601String(),
            'retain_until' => $window?->lastDayEnd->toIso8601String(),
            'data_url' => route('mobile.data.booking', $booking),
            'day_key' => $start->toDateString(),
            'day_label' => $start->isoFormat('ddd D MMM'),
            'time_label' => $timeLabel,
            'venue_name' => $booking->venue?->name,
            'team_name' => $booking->team?->name,
            'team_chip' => $booking->team !== null
                ? ChipTone::vars($booking->team->brandColor()->getColor())
                : null,
            'status' => $booking->status->value,
            'status_label' => $booking->status->getLabel(),
            'status_chip' => $booking->status === BookingStatus::Tentative
                ? ChipTone::vars($booking->status->getColor())
                : null,
            'is_tentative' => $booking->status === BookingStatus::Tentative,
            'is_lead' => $booking->isLead($this->viewer),
            'lead_chip' => $booking->isLead($this->viewer)
                ? ChipTone::vars(Palette::manager())
                : null,
            'attendance' => $own instanceof BookingAttendeeStatus ? $own->value : null,
            'attendance_label' => $own instanceof BookingAttendeeStatus ? $own->getLabel() : null,
            'attendance_chip' => $own instanceof BookingAttendeeStatus
                ? ChipTone::vars($own->getColor())
                : null,
            'attendance_bar' => $barClasses[0] ?? null,
            'url' => MobileUrl::booking($booking),
            'filament_url' => MobileUrl::filamentBooking($booking),
        ];
    }
}
