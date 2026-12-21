<?php

namespace App\Filament\Bookings;

use App\Enums\BookingAttendeeStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Models\Booking;
use App\Tours\TourTarget;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;

class BookingViewRespondActions
{
    public static function make(): ActionGroup
    {
        return ActionGroup::make(BookingResponseChoices::actions())
            ->label(fn (mixed $livewire): string => self::status($livewire)->getLabel())
            ->icon(fn (mixed $livewire): Heroicon => self::status($livewire)->getIcon())
            ->color(fn (mixed $livewire): array => self::status($livewire)->getColor())
            ->button()
            ->extraAttributes(TourTarget::attributes('member.booking.respond'))
            ->extraDropdownAttributes(TourTarget::attributes('member.booking.respond-choice'));
    }

    private static function status(mixed $livewire): BookingAttendeeStatus|PastBookingAttendeeStatus
    {
        $record = is_object($livewire) && method_exists($livewire, 'getRecord')
            ? $livewire->getRecord()
            : null;

        return $record instanceof Booking
            ? BookingResponseChoices::currentStatus($record)
            : BookingAttendeeStatus::NeedsAction;
    }
}
