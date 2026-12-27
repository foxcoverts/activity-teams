<?php

declare(strict_types=1);

namespace App\Filament\Teams\Widgets\Manager;

use App\Enums\AttentionSeverity;
use App\Enums\TentativeTriage;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Support\ManagerAttention;
use Filament\Support\Icons\Heroicon;

class NeedsStaffingWidget extends ManagerSection
{
    protected static ?int $sort = 6;

    protected string $view = 'filament.teams.widgets.manager.needs-staffing';

    public static function canView(): bool
    {
        return static::canViewBookingTriage();
    }

    protected function sectionData(): array
    {
        $attention = $this->attention();
        $rows = $attention->needsStaffing();
        $total = $rows->count();
        $hasAtRisk = $attention->atRisk()->isNotEmpty();

        return [
            'heading' => __('Tentative — Unstaffed / At risk'),
            'icon' => Heroicon::OutlinedClock,
            'iconColor' => ($hasAtRisk ? AttentionSeverity::Destructive : AttentionSeverity::Uncertain)->color(),
            'rows' => $rows->take(ManagerAttention::PREVIEW_LIMIT)->values(),
            'total' => $total,
            'attention' => $attention,
            'seeAllUrl' => BookingResource::getUrl('index', [
                'filters' => [
                    'status' => ['value' => 'tentative'],
                ],
            ]),
            'seeAllLabel' => __('See all tentative bookings'),
            'previewLimit' => ManagerAttention::PREVIEW_LIMIT,
            'atRisk' => TentativeTriage::AtRisk,
            'unstaffed' => TentativeTriage::Unstaffed,
        ];
    }
}
