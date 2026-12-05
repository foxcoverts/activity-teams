<?php

namespace App\Tours\Manager;

use App\Enums\TeamFeature;
use App\Filament\Teams\Resources\EquipmentSets\Pages\ManageEquipmentSets;
use App\Models\Team;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class OrganiseEquipmentSetsTour implements Tour
{
    public const KEY = 'manager.organise-equipment-sets';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 76;
    }

    public function label(): string
    {
        return __('Organise equipment sets');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'kit',
            'gear',
            'groups',
            'organise',
            'organize',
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

        if (! $tenant instanceof Team
            || ! $user->manages($tenant)
            || ! $tenant->featureEnabled(TeamFeature::Debrief)
        ) {
            return false;
        }

        $groupCount = $tenant->equipmentSetGroups()->count();
        $setCount = $tenant->equipmentSets()->count();

        return $groupCount >= 2 && $setCount >= 3;
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a few equipment groups and sets first.');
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
                __('Organise kit'),
                __('With a few groups and sets in place, you can rearrange how kit is listed for debriefs.'),
            ),
            TourStep::make(
                'teams.equipment.group-handle',
                __('Reorder groups'),
                __('Drag a group by its folder handle to change the order groups appear.'),
                'bottom',
            ),
            TourStep::make(
                'teams.equipment.group-move',
                __('Move up or down'),
                __('Use the arrows when you prefer a tap instead of dragging.'),
                'left',
            )->skipIfMissing(),
            TourStep::make(
                'teams.equipment.set-handle',
                __('Move a set'),
                __('Drag a set by its handle into another group. Sets sort alphabetically inside the group.'),
                'bottom',
            ),
            TourStep::make(
                'teams.equipment.set-menu',
                __('More actions'),
                __('Open the menu on a set for :edit, :move, or :remove without dragging.', [
                    'edit' => '<strong>'.__('Edit').'</strong>',
                    'move' => '<strong>'.__('Move to…').'</strong>',
                    'remove' => '<strong>'.__('Remove').'</strong>',
                ]),
                'left',
            ),
            TourStep::make(
                null,
                __('Done'),
                __('Keep groups tidy so leads pick the right kit when they complete a debrief.'),
            ),
        ];
    }
}
