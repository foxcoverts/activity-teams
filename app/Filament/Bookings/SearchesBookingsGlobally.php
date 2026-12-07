<?php

namespace App\Filament\Bookings;

use App\Models\Booking;
use App\Support\BookingWhen;
use Filament\Support\Icons\Heroicon;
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
     * When and venue sit on their own rows under the title, so a long activity and group still fit the results box.
     *
     * @return list<HtmlString>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof Booking) {
            return [];
        }

        $record->loadMissing('venue');

        $details = [
            static::searchDetail(Heroicon::OutlinedClock, BookingWhen::format($record)),
        ];

        if (filled($record->venue?->name)) {
            $details[] = static::searchDetail(Heroicon::OutlinedMapPin, (string) $record->venue->name);
        }

        return $details;
    }

    private static function searchDetail(Heroicon $icon, string $text): HtmlString
    {
        return new HtmlString(view('filament.bookings.global-search-detail', [
            'icon' => $icon,
            'text' => $text,
        ])->render());
    }
}
