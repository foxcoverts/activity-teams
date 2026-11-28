<?php

declare(strict_types=1);

namespace App\Filament\Teams\Widgets\Manager;

use App\Enums\TeamFeature;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseAttention;
use App\Support\Palette;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

class ShopAttentionWidget extends ManagerSection
{
    protected static ?int $sort = 2;

    protected string $view = 'filament.teams.widgets.manager.shop-attention';

    public static function canView(): bool
    {
        $user = auth()->user();
        $team = Filament::getTenant();

        if (! $user instanceof User || ! $team instanceof Team) {
            return false;
        }

        if (! $team->featureEnabled(TeamFeature::Shop) || ! $user->manages($team)) {
            return false;
        }

        return MerchandiseAttention::for($team, $user)->total() > 0;
    }

    protected function sectionData(): array
    {
        $attention = MerchandiseAttention::for($this->team());

        return [
            'heading' => __('Shop'),
            'icon' => Heroicon::OutlinedShoppingBag,
            'iconColor' => Palette::manager(),
            'items' => $attention->items(),
        ];
    }
}
