<?php

namespace App\Tours\Manager;

use App\Filament\Teams\Resources\Venues\Pages\ListVenues;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class VenuesTour implements Tour
{
    public const KEY = 'manager.venues';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 80;
    }

    public function label(): string
    {
        return __('Team venues');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'venues',
            'setup',
            'venue',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ListVenues::class,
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
        // Exact header action labels (GiveVenueAction / Filament CreateAction).
        $give = __('Give a venue');
        $create = __('New venue');

        $steps = [
            TourStep::make(
                null,
                __('Venues'),
                __('Places this team books. Use the catalogue when you can; create a team venue when you cannot.'),
            ),
        ];

        // Give is admin-only — managers never see that header action.
        if (auth()->user()?->isSystemAdmin()) {
            $steps[] = TourStep::make(
                'teams.venues.give',
                $give,
                __('Open :give to add a shared venue when one already exists.', [
                    'give' => '<strong>'.$give.'</strong>',
                ]),
                'bottom',
            )->allowPageInteraction()->advanceOn('click');
            $steps[] = TourStep::make(
                'teams.venues.give-venue',
                __('Choose and add'),
                __('Pick a venue. Stop before confirming if you are only exploring — :give really adds it to the team.', [
                    'give' => '<strong>'.$give.'</strong>',
                ]),
                'bottom',
            )->ensure(TourEnsure::GiveVenueModalOpen)->allowPageInteraction();
        } else {
            $steps[] = TourStep::make(
                null,
                __('Shared venues'),
                __('To use a place that already exists in the catalogue, open :create and pick it on the similar-venues step — or choose it when booking.', [
                    'create' => '<strong>'.$create.'</strong>',
                ]),
            );
        }

        $steps[] = TourStep::make(
            'teams.venues.set-default',
            __('Default venue'),
            __('New bookings prefer the default venue. Change it whenever you like.'),
            'left',
        )->ensure(TourEnsure::ModalClosed);

        // Point at the button only — the create flow is a multi-step wizard; a
        // half tour on the form is worse than leaving people to open it later.
        $steps[] = TourStep::make(
            'teams.venues.create',
            $create,
            __('For a place unique to this team, use :create in the header. It opens a short wizard when you are ready.', [
                'create' => '<strong>'.$create.'</strong>',
            ]),
            'bottom',
        )->allowPageInteraction();

        return $steps;
    }
}
