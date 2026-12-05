<?php

namespace App\Tours\Manager;

use App\Filament\Teams\Resources\Bookings\Pages\CreateBooking;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class CreateBookingTour implements Tour
{
    public const KEY = 'manager.create-booking';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 50;
    }

    public function label(): string
    {
        return __('Create a booking');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'new booking',
            'schedule',
            'create session',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            CreateBooking::class,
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
                __('New booking'),
                __('Plan a session or event for this team.'),
            ),
            TourStep::make(
                'teams.booking.activity',
                __('Activity'),
                __('Choose what you are booking.'),
                'bottom',
            )->allowPageInteraction(),
            TourStep::make(
                'teams.booking.activity-label-toggle',
                __('Activity name'),
                __('Use :set when this booking needs a different name from the catalogue activity.', [
                    'set' => '<strong>'.__('Set activity name').'</strong>',
                ]),
                'left',
            )->allowPageInteraction()->advanceOn('click')->skipIfMissing(),
            TourStep::make(
                'teams.booking.activity-label',
                __('Activity name'),
                __('Type the name guests will see. Leave it blank to keep the catalogue name.'),
                'bottom',
            )->ensure(TourEnsure::BookingActivityLabelOpen)->allowPageInteraction()->skipIfMissing(),
            TourStep::make(
                'teams.booking.when',
                __('When'),
                __('Set the start and end. Times never show seconds.'),
                'bottom',
            )->allowPageInteraction(),
            TourStep::make(
                'teams.booking.venue',
                __('Where'),
                __('Pick a venue this team uses, or choose :private for a one-off place.', [
                    'private' => '<strong>'.__('Private address').'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction(),
            TourStep::make(
                'teams.booking.create',
                __('Create'),
                __('Press :create when you are ready. Invitees will see the booking on Home.', [
                    'create' => '<strong>'.__('Create').'</strong>',
                ]),
                'top',
            ),
            TourStep::make(
                null,
                __('After create'),
                __('You land on the booking view. Invite people from the guest list there.'),
            ),
        ];
    }
}
