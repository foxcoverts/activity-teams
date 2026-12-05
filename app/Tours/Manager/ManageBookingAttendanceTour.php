<?php

namespace App\Tours\Manager;

use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

class ManageBookingAttendanceTour implements Tour
{
    public const KEY = 'manager.manage-booking-attendance';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 56;
    }

    public function label(): string
    {
        return __('Add or edit attendance');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'roll call',
            'rollcall',
            'register',
            'present',
            'attendance',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ViewBooking::class,
        ];
    }

    public function autoStart(): bool
    {
        return false;
    }

    public function isOffered(User $user): bool
    {
        return $user->managedTeams()->exists();
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Team || ! $user->manages($tenant)) {
            return false;
        }

        if ($pageClass !== ViewBooking::class) {
            return $this->suitableBooking($user) instanceof Booking;
        }

        $booking = $this->resolveBooking();

        return $booking instanceof Booking
            && $booking->team_id === $tenant->getKey()
            && ! $booking->isCancelled()
            && $this->hasOtherAttendee($booking, $user);
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        if ($this->suitableBooking($user, excludeCurrent: true) instanceof Booking) {
            return __('This tour needs another person on the booking.');
        }

        return __('This tour needs another person on the booking. Invite someone first.');
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        $booking = $this->suitableBooking($user, excludeCurrent: $pageClass === ViewBooking::class);

        if (! $booking instanceof Booking) {
            return null;
        }

        $booking->loadMissing('team');

        if ($booking->team === null) {
            return null;
        }

        try {
            return ViewBooking::getUrl(
                ['record' => $booking],
                panel: 'teams',
                tenant: $booking->team,
            );
        } catch (\Throwable) {
            return null;
        }
    }

    public function recoveryLabel(): string
    {
        return __('Open booking');
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * @return list<TourStep>
     */
    public function steps(): array
    {
        return [
            TourStep::make(
                null,
                __('Attendance'),
                __('Managers can put someone on the guest list with a response already set, or change how an invited person has answered.'),
            ),
            TourStep::make(
                'member.booking.people',
                __('Guest list'),
                __('Everyone on this booking appears here. Add someone new, or edit an existing response from their row menu.'),
                'left',
            ),
            TourStep::make(
                'teams.booking.people-menu',
                __('People'),
                __('Open :people when you need to add a team member who is not on this booking yet.', [
                    'people' => '<strong>'.__('People').'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.booking.add',
                __('Add'),
                __('Choose :add to place them on the list with a status you set.', [
                    'add' => '<strong>'.__('Add').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::BookingPeopleMenuOpen)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.booking.add-form',
                __('Add with a response'),
                __('Pick the person and their status. Stop before saving if you are only exploring — it really updates the guest list.'),
                'bottom',
            )->ensure(TourEnsure::BookingAddModalOpen)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.booking.attendance-menu',
                __('Someone already invited'),
                __('Open the row menu on a person to change their response without waiting for them.'),
                'left',
            )->ensure(TourEnsure::BookingAttendancePersonVisible)
                ->allowPageInteraction()
                ->advanceOn('click')
                ->skipIfMissing(),
            TourStep::make(
                'teams.booking.edit-attendance',
                __('Edit'),
                __('Choose :edit to open their attendance.', [
                    'edit' => '<strong>'.__('Edit').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::BookingAttendanceMenuOpen)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.booking.edit-attendance-form',
                __('Edit attendance'),
                __('Update their status or note. Stop before saving if you are only exploring — the change is real.'),
                'bottom',
            )->ensure(TourEnsure::BookingEditAttendanceModalOpen)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                null,
                __('Done'),
                __('When a session is ready for roll-call, :confirm replaces :people and covers the same add-and-update work in one place.', [
                    'confirm' => '<strong>'.__('Confirm attendees').'</strong>',
                    'people' => '<strong>'.__('People').'</strong>',
                ]),
            )->ensure(TourEnsure::ModalClosed),
        ];
    }

    private function hasOtherAttendee(Booking $booking, User $user): bool
    {
        $booking->loadMissing('attendees');

        return $booking->attendees->contains(
            fn (User $attendee): bool => ! $attendee->is($user),
        );
    }

    private function suitableBooking(User $user, bool $excludeCurrent = false): ?Booking
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Team || ! $user->manages($tenant)) {
            return null;
        }

        $current = $this->resolveBooking();

        if (
            ! $excludeCurrent
            && $current instanceof Booking
            && $current->team_id === $tenant->getKey()
            && ! $current->isCancelled()
            && $this->hasOtherAttendee($current, $user)
        ) {
            return $current;
        }

        return Booking::query()
            ->where('team_id', $tenant->getKey())
            ->notCancelled()
            ->whereHas(
                'attendees',
                fn ($attendees) => $attendees->where('users.id', '!=', $user->getKey()),
            )
            ->when(
                $excludeCurrent && $current instanceof Booking,
                fn ($bookings) => $bookings->whereKeyNot($current->getKey()),
            )
            ->orderByDesc('start_at')
            ->first();
    }

    private function resolveBooking(): ?Booking
    {
        $record = request()->route('record');

        if ($record instanceof Booking) {
            return $record;
        }

        if (is_string($record) || is_int($record)) {
            return Booking::query()->find($record);
        }

        $referer = request()->headers->get('Referer');

        if (! is_string($referer) || $referer === '') {
            return null;
        }

        $path = parse_url($referer, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return null;
        }

        try {
            $route = app('router')->getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }

        $fromReferer = $route->parameter('record');

        if ($fromReferer instanceof Booking) {
            return $fromReferer;
        }

        if (is_string($fromReferer) || is_int($fromReferer)) {
            return Booking::query()->find($fromReferer);
        }

        return null;
    }
}
