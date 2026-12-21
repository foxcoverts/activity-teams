<?php

namespace App\Filament\Bookings;

use App\Filament\Support\GlobalSearchDetail;
use App\Models\Booking;
use App\Support\BookingWhen;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/** display_name is a computed accessor, so Filament must not treat it as a searchable column. */
trait SearchesBookingsGlobally
{
    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [
            'activity_label',
            'activity.name',
            'group_name',
            'audience.name',
        ];
    }

    /**
     * Upcoming bookings first (soonest first), then past bookings (most recent first).
     *
     * @param  Builder<Model>  $query
     */
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $column = $query->getModel()->qualifyColumn('start_at');
        $now = now()->toDateTimeString();

        $query->reorder()
            ->orderByRaw("case when {$column} >= ? then 0 else 1 end", [$now])
            ->orderByRaw("case when {$column} >= ? then {$column} end asc", [$now])
            ->orderByRaw("case when {$column} < ? then {$column} end desc", [$now]);
    }

    /**
     * When and venue sit on their own rows under the title, so a long activity and group still fit the results box.
     * On the member panel, the team name follows so cross-team results stay clear.
     *
     * @return list<HtmlString>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof Booking) {
            return [];
        }

        $record->loadMissing('venue', 'team');

        $details = [
            GlobalSearchDetail::row(Heroicon::OutlinedClock, BookingWhen::format($record)),
        ];

        if (filled($record->venue?->name)) {
            $details[] = GlobalSearchDetail::row(Heroicon::OutlinedMapPin, (string) $record->venue->name);
        }

        return GlobalSearchDetail::withTeam($details, $record->team);
    }
}
