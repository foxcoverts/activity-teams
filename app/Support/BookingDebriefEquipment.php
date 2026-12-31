<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\EquipmentSet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class BookingDebriefEquipment
{
    /**
     * @return Collection<int, EquipmentSet>
     */
    public static function eligibleFor(Booking $booking): Collection
    {
        $booking->loadMissing(['team', 'activity']);

        if ($booking->team === null) {
            return new Collection;
        }

        $query = EquipmentSet::with('equipmentSetGroup')
            ->where('equipment_sets.team_id', $booking->team->getKey())
            ->join('equipment_set_groups', 'equipment_sets.equipment_set_group_id', '=', 'equipment_set_groups.id')
            ->orderBy('equipment_set_groups.rank')
            ->orderBy('equipment_sets.name')
            ->select('equipment_sets.*');

        if (filled($booking->activity_id)) {
            $query->whereHas(
                'activities',
                fn (Builder $activities) => $activities->whereKey($booking->activity_id),
            );
        }

        return $query->get();
    }
}
