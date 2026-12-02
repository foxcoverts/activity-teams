<?php

namespace App\Filament\Member\Widgets;

use App\Models\Booking;
use App\Support\LeadAttendanceWarning;
use App\Support\LeadTourBookings;

class NextLedBookingWidget extends DashboardSection
{
    protected static ?int $sort = 6;

    protected string $view = 'filament.member.widgets.next-led-booking';

    protected function sectionData(): array
    {
        $dashboard = $this->dashboard();
        $rows = $dashboard->nextLedDay();
        $preferred = (new LeadTourBookings($dashboard->user, $dashboard->team))->preferredWithSource();

        return [
            'rows' => $rows,
            'warnings' => $rows->mapWithKeys(fn (Booking $booking): array => [
                $booking->getKey() => $booking->attendees->first()?->attendance?->isAccepted()
                    ? null
                    : LeadAttendanceWarning::message($booking),
            ])->all(),
            'leadTourOpenId' => ($preferred['source'] ?? null) === LeadTourBookings::SOURCE_NEXT_LED
                ? $preferred['booking']?->getKey()
                : null,
        ];
    }
}
