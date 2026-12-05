<?php

namespace App\Tours\Manager;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\EquipmentSets\Pages\ManageEquipmentSets;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class EquipmentSetsTour implements Tour
{
    public const KEY = 'manager.equipment-sets';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 75;
    }

    public function label(): string
    {
        return __('Equipment sets');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'kit',
            'gear',
            'equipment',
            'sets',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            ManageEquipmentSets::class,
        ];
    }

    public function autoStart(): bool
    {
        return false;
    }

    public function isOffered(User $user): bool
    {
        return $user->managedTeams()
            ->get()
            ->contains(fn (Team $team): bool => $team->featureEnabled(TeamFeature::Debrief));
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team
            && $user->manages($tenant)
            && $tenant->featureEnabled(TeamFeature::Debrief);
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
                __('Equipment sets'),
                __('Groups of kit this team uses on sessions. Leads pick sets when they complete a debrief.'),
            ),
            TourStep::make(
                'teams.equipment.group',
                __('Groups'),
                __('Sets sit in groups. A default :equipment group is ready when you first open this page.', [
                    'equipment' => '<strong>'.__('Equipment').'</strong>',
                ]),
                'bottom',
            ),
            TourStep::make(
                'teams.equipment.set',
                __('A set'),
                __('Each set has a name and optional activity badges so the right kit shows on matching bookings.'),
                'bottom',
            )->skipIfMissing(),
            TourStep::make(
                'teams.equipment.add-set',
                __('Add set'),
                __('Open :add to create a set in this group.', [
                    'add' => '<strong>'.__('Add set').'</strong>',
                ]),
                'left',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                'teams.equipment.add-set-form',
                __('New set'),
                __('Name the set and optionally link activities. Stop before :create if you are only exploring — it really saves the set.', [
                    'create' => '<strong>'.__('Create').'</strong>',
                ]),
                'bottom',
            )->ensure(TourEnsure::EquipmentAddSetModalOpen)->allowPageInteraction(),
            TourStep::make(
                'teams.equipment.new-group',
                __('New group'),
                __('Use :new when kit belongs in a separate group (for example climbing vs camping).', [
                    'new' => '<strong>'.__('New group').'</strong>',
                ]),
                'bottom',
            )->ensure(TourEnsure::ModalClosed),
            TourStep::make(
                null,
                __('Done'),
                __('When you have a few groups and sets, Help can walk you through rearranging them.'),
            ),
        ];
    }
}
