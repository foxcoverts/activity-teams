<?php

namespace App\Filament\Teams\Resources\MerchandiseBackorders;

use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Resources\MerchandiseBackorders\Pages\ManageMerchandiseBackorders;
use App\Filament\Teams\Resources\MerchandiseBackorders\Pages\ViewMerchandiseBackorder;
use App\Filament\Teams\Resources\MerchandiseBackorders\Schemas\MerchandiseBackorderInfolist;
use App\Filament\Teams\Resources\MerchandiseBackorders\Tables\MerchandiseBackordersTable;
use App\Models\MerchandiseBackorder;
use App\Models\Team;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MerchandiseBackorderResource extends Resource
{
    protected static ?string $model = MerchandiseBackorder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Merchandise;

    protected static ?string $navigationParentItem = 'Orders';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Backorders';

    protected static ?string $modelLabel = 'backorder';

    protected static ?string $pluralModelLabel = 'backorders';

    protected static ?string $slug = 'backorders';

    public static function getRecordTitle(?Model $record): string|Htmlable
    {
        if (! $record instanceof MerchandiseBackorder) {
            return parent::getRecordTitle($record);
        }

        $record->loadMissing('supplier');

        $supplierName = $record->supplier?->name ?? __('Supplier');

        if ($record->isDraft()) {
            return __('Draft — :supplier', ['supplier' => $supplierName]);
        }

        $when = $record->sent_at?->timezone(config('app.timezone'))?->format('j M Y');

        return $when
            ? __(':supplier — :date', ['supplier' => $supplierName, 'date' => $when])
            : $supplierName;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return MerchandiseBackorderInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MerchandiseBackordersTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['supplier', 'lines'])
            ->withCount('lines')
            ->latest('sent_at')
            ->latest('updated_at');

        $tenant = Filament::getTenant();
        if ($tenant instanceof Team) {
            $query->whereBelongsTo($tenant);
        }

        return $query;
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ManageMerchandiseBackorders::route('/'),
            'view' => ViewMerchandiseBackorder::route('/{record}'),
        ];
    }
}
