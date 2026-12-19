<?php

namespace App\Filament\Teams\Resources\MerchandiseHistories;

use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Resources\MerchandiseHistories\Pages\CreateMerchandiseHistory;
use App\Filament\Teams\Resources\MerchandiseHistories\Pages\EditMerchandiseHistory;
use App\Filament\Teams\Resources\MerchandiseHistories\Pages\ListMerchandiseHistories;
use App\Filament\Teams\Resources\MerchandiseHistories\Pages\ViewMerchandiseHistory;
use App\Filament\Teams\Resources\MerchandiseHistories\Schemas\MerchandiseHistoryForm;
use App\Filament\Teams\Resources\MerchandiseHistories\Schemas\MerchandiseHistoryInfolist;
use App\Filament\Teams\Resources\MerchandiseHistories\Tables\MerchandiseHistoriesTable;
use App\Models\MerchandiseHistory;
use App\Models\Team;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MerchandiseHistoryResource extends Resource
{
    protected static ?string $model = MerchandiseHistory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Merchandise;

    protected static ?string $navigationParentItem = 'Orders';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'History';

    protected static ?string $modelLabel = 'history entry';

    protected static ?string $pluralModelLabel = 'history';

    protected static ?string $slug = 'order-history';

    public static function form(Schema $schema): Schema
    {
        return MerchandiseHistoryForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return MerchandiseHistoryInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MerchandiseHistoriesTable::configure($table);
    }

    /**
     * @return Builder<MerchandiseHistory>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<MerchandiseHistory> $query */
        $query = parent::getEloquentQuery()
            ->with(['user', 'variant.item']);

        $tenant = Filament::getTenant();
        if ($tenant instanceof Team) {
            $query->whereBelongsTo($tenant);
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMerchandiseHistories::route('/'),
            'create' => CreateMerchandiseHistory::route('/create'),
            'view' => ViewMerchandiseHistory::route('/{record}'),
            'edit' => EditMerchandiseHistory::route('/{record}/edit'),
        ];
    }
}
