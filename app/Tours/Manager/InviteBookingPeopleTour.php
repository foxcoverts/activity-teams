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

class InviteBookingPeopleTour implements Tour
{
    public const KEY = 'manager.invite-booking-people';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 55;
    }

    public function label(): string
    {
        return __('Invite people to a booking');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'invite',
            'attendees',
            'guests',
            'people',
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

        return $tenant instanceof Team && $user->manages($tenant);
    }

    public function recoveryUrl(User $user, ?string $pageClass): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Team || ! $user->manages($tenant)) {
            return null;
        }

        $booking = Booking::query()
            ->where('team_id', $tenant->getKey())
            ->notCancelled()
            ->orderByDesc('start_at')
            ->first();

        if (! $booking instanceof Booking) {
            return null;
        }

        try {
            return ViewBooking::getUrl(
                ['record' => $booking],
                panel: 'teams',
                tenant: $tenant,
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
                __('Guest list'),
                __('After you create a booking, invite helpers from the guest list on the booking view.'),
            ),
            TourStep::make(
                'member.booking.people',
                __('People on this booking'),
                __('Everyone invited or added appears here, grouped by how they answered.'),
                'left',
            ),
            TourStep::make(
                'teams.booking.people-menu',
                __('People'),
                __('Open :people to invite from your team or add someone already on the team with a response.', [
                    'people' => '<strong>'.__('People').'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.booking.invite',
                __('Invite'),
                __('Choose :invite to pick members who are not on this booking yet.', [
                    'invite' => '<strong>'.__('Invite').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::BookingPeopleMenuOpen)->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.booking.invite-panel',
                __('Send invites'),
                __('Select people and send when you are ready. Stop before sending if you are only exploring — invites really go out.'),
                'bottom',
            )->ensure(TourEnsure::BookingInviteModalOpen)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                null,
                __('Done'),
                __('Invited people see the booking under Needs your response on Home until they answer.'),
            )->ensure(TourEnsure::ModalClosed),
        ];
    }
}
