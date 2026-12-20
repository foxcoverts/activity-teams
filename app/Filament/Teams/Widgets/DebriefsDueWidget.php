<?php

namespace App\Filament\Teams\Widgets;

use App\Filament\Member\Widgets\DebriefsDueWidget as MemberDebriefsDueWidget;
use App\Filament\Teams\Widgets\Concerns\ScopedToTeam;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

class DebriefsDueWidget extends MemberDebriefsDueWidget
{
    use ScopedToTeam;

    protected function sectionData(): array
    {
        return [
            ...parent::sectionData(),
            'showTeam' => false,
        ];
    }

    /**
     * @return Collection<int, Booking>
     */
    protected function outstanding(User $user): Collection
    {
        $team = $this->dashboard()->team;

        return parent::outstanding($user)
            ->when(
                $team instanceof Team,
                fn (Collection $bookings): Collection => $bookings
                    ->where('team_id', $team->getKey())
                    ->values(),
            );
    }
}
