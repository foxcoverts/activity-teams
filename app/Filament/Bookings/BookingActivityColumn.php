<?php

namespace App\Filament\Bookings;

use App\Enums\BookingAttendeeStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Models\Booking;
use App\Support\BookingAttendanceBar;
use Awcodes\BadgeableColumn\Components\BadgeableColumn;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

final class BookingActivityColumn
{
    public static function make(): BadgeableColumn
    {
        return BadgeableColumn::make('display_name')
            ->label(__('Activity'))
            ->state(fn (Booking $record): string => $record->display_name)
            ->description(fn (Booking $record): ?string => $record->venue?->name)
            ->wrap()
            ->icon(fn (Booking $record): Heroicon => $record->status->getIcon())
            ->iconColor(fn (Booking $record): array => $record->status->getColor())
            ->iconPosition(IconPosition::Before)
            ->tooltip(function (Booking $record): string {
                $parts = [$record->status->getLabel()];

                $parts[] = $record->originalActivityNoteFor(auth()->user());

                return implode(' · ', array_filter($parts));
            })
            ->searchable(query: fn (Builder $query, string $search): Builder => $query
                ->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('activity_label', 'like', "%{$search}%")
                        ->orWhere('group_name', 'like', "%{$search}%")
                        ->orWhereHas('activity', fn (Builder $activityQuery) => $activityQuery
                            ->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('audience', fn (Builder $audienceQuery) => $audienceQuery
                            ->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('venue', fn (Builder $venueQuery) => $venueQuery
                            ->where('name', 'like', "%{$search}%"));
                }));
    }

    public static function attendanceStatusColumn(): TextColumn
    {
        return TextColumn::make('attendance_status')
            ->label(__('Your response'))
            ->state(fn (Booking $record): BookingAttendeeStatus|PastBookingAttendeeStatus|null => self::attendance($record))
            ->badge()
            ->placeholder('-')
            ->visibleFrom('md');
    }

    /**
     * Left attendance bar on the table row (same colours as the calendar list).
     *
     * @return list<string>
     */
    public static function attendanceRecordClasses(Booking $record): array
    {
        return BookingAttendanceBar::recordClasses(self::attendance($record));
    }

    private static function attendance(Booking $record): BookingAttendeeStatus|PastBookingAttendeeStatus|null
    {
        return $record->attendees
            ->firstWhere('id', auth()->id())
            ?->attendance
            ?->status;
    }
}
