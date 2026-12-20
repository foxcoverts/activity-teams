<?php

namespace App\Filament\Bookings;

use App\Enums\BookingAttendeeStatus;
use App\Enums\PastBookingAttendeeStatus;
use App\Models\Booking;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;

class DashboardRespondActions
{
    public static function make(?Booking $booking = null, mixed $livewire = null, bool $tourTarget = false): ActionGroup
    {
        $status = $booking instanceof Booking
            ? BookingResponseChoices::currentStatus($booking)
            : BookingAttendeeStatus::NeedsAction;

        $arguments = $booking instanceof Booking
            ? ['booking' => (string) $booking->getKey()]
            : [];

        $actions = array_map(
            function (Action $action) use ($arguments, $booking, $livewire): Action {
                if ($arguments !== []) {
                    $action = $action($arguments);
                }

                if ($booking instanceof Booking) {
                    $action->record($booking);
                }

                if ($livewire !== null) {
                    $action->livewire($livewire);
                }

                return $action;
            },
            BookingResponseChoices::actions(),
        );

        $group = ActionGroup::make($actions)
            ->label(static::triggerLabel($status))
            ->color(static::triggerColor($status))
            ->icon(Heroicon::OutlinedQuestionMarkCircle)
            ->button()
            // Keep the panel in-tree for the tour so we can highlight the whole list;
            // other dashboard rows still teleport to avoid overflow clipping.
            ->dropdownTeleport(! $tourTarget);

        if ($tourTarget) {
            $group
                ->extraAttributes(TourTarget::attributes('member.dashboard.respond'))
                ->extraDropdownAttributes(TourTarget::attributes('member.dashboard.respond-choice'));
        }

        if ($booking instanceof Booking) {
            $group->record($booking);
        }

        if ($livewire !== null) {
            $group->livewire($livewire);
        }

        return $group;
    }

    public static function triggerLabel(BookingAttendeeStatus|PastBookingAttendeeStatus $status): string
    {
        return $status->isSame(BookingAttendeeStatus::Tentative)
            ? __('Confirm')
            : __('Respond');
    }

    /**
     * @return string|array<int, string>
     */
    public static function triggerColor(BookingAttendeeStatus|PastBookingAttendeeStatus $status): string|array
    {
        return $status->isSame(BookingAttendeeStatus::Tentative)
            ? Palette::uncertain()
            : 'primary';
    }
}
