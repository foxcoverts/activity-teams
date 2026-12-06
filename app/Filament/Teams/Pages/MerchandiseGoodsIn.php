<?php

namespace App\Filament\Teams\Pages;

use App\Enums\TeamFeature;
use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Resources\MerchandiseBackorders\MerchandiseBackorderResource;
use App\Models\MerchandiseBackorder;
use App\Models\Team;
use App\Models\User;
use App\Tours\TourTarget;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class MerchandiseGoodsIn extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Merchandise;

    protected static ?string $navigationParentItem = 'Orders';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Goods-in';

    protected static ?string $slug = 'goods-in';

    protected string $view = 'filament-panels::pages.page';

    public static function getNavigationLabel(): string
    {
        return __('Goods-in');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Goods-in');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $team = Filament::getTenant();

        return $user instanceof User
            && $team instanceof Team
            && $team->featureEnabled(TeamFeature::Shop)
            && $user->manages($team);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->goodsInQuery())
            ->extraAttributes(TourTarget::attributes('teams.merchandise.goods-in'))
            ->columns([
                TextColumn::make('supplier.name')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('sent_at')
                    ->label(__('Sent'))
                    ->dateTime('j M Y H:i')
                    ->sortable(),
                TextColumn::make('pending_lines_count')
                    ->label(__('Awaiting'))
                    ->sortable(),
            ])
            ->defaultSort('sent_at', 'desc')
            ->recordActions([
                ViewAction::make()
                    ->url(fn (MerchandiseBackorder $record): string => MerchandiseBackorderResource::getUrl('view', [
                        'record' => $record,
                    ])),
            ])
            ->recordUrl(fn (MerchandiseBackorder $record): string => MerchandiseBackorderResource::getUrl('view', [
                'record' => $record,
            ]));
    }

    /**
     * @return Builder<MerchandiseBackorder>
     */
    private function goodsInQuery(): Builder
    {
        $team = Filament::getTenant();
        assert($team instanceof Team);

        return MerchandiseBackorder::query()
            ->whereBelongsTo($team)
            ->sent()
            ->with('supplier')
            ->withCount([
                'lines as pending_lines_count' => fn (Builder $lines): Builder => $lines
                    ->whereNull('arrived_at')
                    ->whereColumn('handed_over_quantity', '<', 'quantity'),
            ])
            ->whereHas(
                'lines',
                fn (Builder $lines): Builder => $lines
                    ->whereNull('arrived_at')
                    ->whereColumn('handed_over_quantity', '<', 'quantity'),
            );
    }
}
