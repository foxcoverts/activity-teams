<?php

namespace App\Filament\Teams\Resources\Venues;

use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Resources\Venues\Pages\CreateVenue;
use App\Filament\Teams\Resources\Venues\Pages\EditVenue;
use App\Filament\Teams\Resources\Venues\Pages\ListVenues;
use App\Filament\Teams\Resources\Venues\Pages\ViewVenue;
use App\Filament\Teams\Resources\Venues\Tables\VenuesTable;
use App\Filament\Venues\VenueInfolist;
use App\Filament\Venues\VenueLocationSchema;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VenueResource extends Resource
{
    protected static ?string $model = Venue::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Setup;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Venues';

    protected static ?string $modelLabel = 'venue';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isScopedToTenant = false;

    /**
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'street', 'street2', 'city', 'region', 'postcode', 'notes'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        assert($record instanceof Venue);

        $place = $record->optionPlaceHint();

        return filled($place) ? [__('Place') => $place] : [];
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();
        $team = static::currentTeam();

        return $user instanceof User
            && $team instanceof Team
            && ($user->manages($team) || $user->isSystemAdmin());
    }

    /**
     * @return Builder<Venue>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Venue> $query */
        $query = parent::getEloquentQuery();
        $team = static::currentTeam();

        if (! $team instanceof Team) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereHas(
            'teams',
            fn (Builder $teams) => $teams->whereKey($team->getKey()),
        );
    }

    public static function infolist(Schema $schema): Schema
    {
        return VenueInfolist::configure($schema);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components(VenueLocationSchema::components(
                includeNotes: true,
                includeCentreQualifications: true,
            ));
    }

    public static function table(Table $table): Table
    {
        return VenuesTable::configure($table);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListVenues::route('/'),
            'create' => CreateVenue::route('/create'),
            'view' => ViewVenue::route('/{record}'),
            'edit' => EditVenue::route('/{record}/edit'),
        ];
    }

    public static function currentTeam(): ?Team
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team ? $tenant : null;
    }
}
