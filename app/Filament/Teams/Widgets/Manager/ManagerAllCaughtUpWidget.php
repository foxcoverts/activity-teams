<?php

declare(strict_types=1);

namespace App\Filament\Teams\Widgets\Manager;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Support\ManagerAttention;
use App\Support\MerchandiseAttention;

class ManagerAllCaughtUpWidget extends ManagerSection
{
    protected static ?int $sort = 1;

    protected string $view = 'filament.teams.widgets.manager.all-caught-up';

    protected function sectionData(): array
    {
        $attention = $this->attention();
        $canBrowseBookings = static::canViewBookingTriage();
        $team = $this->team();
        $shopQuiet = ! $team->featureEnabled(TeamFeature::Shop)
            || MerchandiseAttention::for($team)->total() === 0;

        return [
            'caughtUp' => $attention->outstandingDebriefs()->isEmpty()
                && $attention->needsLead()->isEmpty()
                && $attention->readyToConfirm()->isEmpty()
                && $attention->needsStaffing()->isEmpty()
                && $attention->bouncedMembers()->isEmpty()
                && $shopQuiet,
            'bookingsUrl' => $canBrowseBookings
                ? BookingResource::getUrl('index', [
                    'filters' => [
                        'status' => ['value' => 'tentative'],
                    ],
                ])
                : null,
            'previewLimit' => ManagerAttention::PREVIEW_LIMIT,
        ];
    }
}
