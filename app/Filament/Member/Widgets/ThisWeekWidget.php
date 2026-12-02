<?php

namespace App\Filament\Member\Widgets;

use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Support\LeadTourBookings;

class ThisWeekWidget extends DashboardSection
{
    use RespondsFromDashboard;

    protected static ?int $sort = 3;

    protected string $view = 'filament.member.widgets.this-week';

    protected function sectionData(): array
    {
        $dashboard = $this->dashboard();
        $preferred = (new LeadTourBookings($dashboard->user, $dashboard->team))->preferredWithSource();

        return [
            ...$dashboard->thisWeek(),
            'rotaUrl' => BookingResource::getUrl('index', ['tab' => 'rota']),
            'leadTourOpenId' => ($preferred['source'] ?? null) === LeadTourBookings::SOURCE_THIS_WEEK
                ? $preferred['booking']?->getKey()
                : null,
        ];
    }
}
