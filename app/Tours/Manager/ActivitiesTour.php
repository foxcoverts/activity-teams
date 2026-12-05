<?php

namespace App\Tours\Manager;

use App\Filament\Teams\Resources\Activities\Pages\ListActivities;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class ActivitiesTour implements Tour
{
    public const KEY = 'manager.activities';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 70;
    }

    public function label(): string
    {
        return __('Team activities');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'activities',
            'setup',
            'activity',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ListActivities::class,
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
        // Same wording as GiveActivityAction (admin vs manager).
        $catalogueAction = $this->catalogueActionLabel();
        $isSystemAdmin = auth()->user()?->isSystemAdmin() === true;

        $steps = [
            TourStep::make(
                null,
                __('Activities'),
                __('Activities this team can book. New ones come from the shared catalogue.'),
            ),
        ];

        $steps[] = TourStep::make(
            'teams.activities.give',
            $catalogueAction,
            __('Open :give to add an activity from the catalogue.', [
                'give' => '<strong>'.$catalogueAction.'</strong>',
            ]),
            'bottom',
        )->allowPageInteraction()->advanceOn('click');

        $steps[] = TourStep::make(
            'teams.activities.give-activity',
            __('Choose and add'),
            __('Pick an activity. Stop before confirming if you are only exploring — :give really adds it to the team.', [
                'give' => '<strong>'.$catalogueAction.'</strong>',
            ]),
            'bottom',
        )->ensure(TourEnsure::GiveActivityModalOpen)->allowPageInteraction();

        // Managers can add from the catalogue; only a site admin can create new
        // catalogue activities when something is missing.
        if (! $isSystemAdmin) {
            $steps[] = TourStep::make(
                null,
                __('Need something else?'),
                __('If the activity you need is not in the catalogue, ask a site admin to add it.'),
            )->ensure(TourEnsure::ModalClosed);
        }

        $steps[] = TourStep::make(
            'teams.activities.set-default',
            __('Default activity'),
            __('New bookings prefer the default activity. You can change it whenever you like.'),
            'left',
        )->ensure(TourEnsure::ModalClosed);

        $steps[] = TourStep::make(
            'teams.activities.default-audience',
            __('Default audience'),
            __('Each activity can also prefer a default audience for new bookings. Tap the cell to change it.'),
            'left',
        )->allowPageInteraction()->skipIfMissing();

        $steps[] = TourStep::make(
            null,
            __('Done'),
            __(':give stays in the header on this list.', [
                'give' => '<strong>'.$catalogueAction.'</strong>',
            ]),
        );

        return $steps;
    }

    private function catalogueActionLabel(): string
    {
        return auth()->user()?->isSystemAdmin()
            ? __('Give an activity')
            : __('Add an activity');
    }
}
