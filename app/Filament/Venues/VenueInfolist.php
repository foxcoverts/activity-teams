<?php

namespace App\Filament\Venues;

use App\Models\Venue;
use Darkclow4\FilamentMapPicker\Infolists\Components\MapEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class VenueInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Venue Details'))
                    ->icon(Heroicon::BuildingOffice)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('address')
                            ->label(__('Address'))
                            ->state(fn (Venue $record): array => $record->location->addressArray())
                            ->listWithLineBreaks()
                            ->hidden(fn (Venue $record): bool => empty($record->location->addressArray())),
                        TextEntry::make('notes')
                            ->visible(fn (Venue $record): bool => filled($record->notes))
                            ->columnSpanFull(),
                        TextEntry::make('requires_centre_qualifications')
                            ->label(__('Requires centre qualifications?'))
                            ->formatStateUsing(fn (bool $state): string => $state ? __('Yes') : __('No')),
                    ]),
                Section::make(__('Location'))
                    ->icon(Heroicon::Map)
                    ->columns(1)
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'venue-map-panel'])
                    ->schema([
                        MapEntry::make('location')
                            ->hiddenLabel()
                            ->state(fn (Venue $record): array => [
                                'lat' => (float) $record->latitude,
                                'lng' => (float) $record->longitude,
                            ])
                            ->interactive()
                            ->height(360)
                            ->zoom(15),
                    ])
                    ->visible(fn (Venue $record): bool => is_numeric($record->latitude) && is_numeric($record->longitude)),
            ]);
    }
}
