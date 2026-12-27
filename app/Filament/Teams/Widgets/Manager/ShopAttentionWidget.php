<?php

declare(strict_types=1);

namespace App\Filament\Teams\Widgets\Manager;

use App\Enums\TeamFeature;
use App\Models\Team;
use App\Models\User;
use App\Support\MerchandiseAttention;
use App\Support\Palette;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

class ShopAttentionWidget extends ManagerSection implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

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

    public function shopSummaryHelpAction(): Action
    {
        return Action::make('shopSummaryHelp')
            ->label(__('About the Shop summary'))
            ->icon(Heroicon::OutlinedQuestionMarkCircle)
            ->iconButton()
            ->color(Palette::neutral())
            ->modalHeading(__('Shop summary'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'))
            ->modalContent(fn (): View => view('filament.teams.widgets.manager.shop-summary-help', [
                'summaries' => MerchandiseAttention::summaries(),
            ]));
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
