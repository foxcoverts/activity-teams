<?php

declare(strict_types=1);

namespace App\Filament\Teams\Widgets;

use App\Filament\Member\Widgets\NextLedBookingWidget as MemberNextLedBookingWidget;
use App\Filament\Teams\Widgets\Concerns\ScopedToTeam;

class NextLedBookingWidget extends MemberNextLedBookingWidget
{
    use ScopedToTeam;

    protected function sectionData(): array
    {
        return [
            ...parent::sectionData(),
            'showTeam' => false,
        ];
    }
}
