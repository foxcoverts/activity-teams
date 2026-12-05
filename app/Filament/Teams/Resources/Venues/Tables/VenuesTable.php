<?php

namespace App\Filament\Teams\Resources\Venues\Tables;

use App\Filament\Support\RefreshesNavigationChrome;
use App\Filament\Teams\Resources\Venues\VenueResource;
use App\Models\Team;
use App\Models\Venue;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Component;

class VenuesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->description(fn (Venue $record): string => implode(', ', $record->location->addressArray()))
                    ->searchable(['name', 'street', 'street2', 'city', 'region', 'postcode']),
                TextColumn::make('default_venue')
                    ->label(__('Default'))
                    ->state(fn (Venue $record): string => VenueResource::currentTeam()?->default_venue_id === $record->getKey()
                        ? __('Default')
                        : __('Set as default'))
                    ->badge(fn (Venue $record): bool => VenueResource::currentTeam()?->default_venue_id === $record->getKey())
                    ->color(fn (Venue $record): string|array => VenueResource::currentTeam()?->default_venue_id === $record->getKey()
                        ? Palette::positive()
                        : 'primary')
                    ->extraAttributes(fn (Venue $record): array => VenueResource::currentTeam()?->default_venue_id === $record->getKey()
                        ? TourTarget::attributes('teams.venues.set-default')
                        : [
                            'class' => 'team-default-action',
                            ...TourTarget::attributes('teams.venues.set-default'),
                        ])
                    ->disabledClick(fn (Venue $record): bool => VenueResource::currentTeam()?->default_venue_id === $record->getKey())
                    ->action(
                        Action::make('setDefault')
                            ->label('Set as default')
                            ->color('primary')
                            ->authorize(fn (): bool => VenueResource::canViewAny())
                            ->visible(fn (Venue $record): bool => VenueResource::currentTeam()?->default_venue_id !== $record->getKey())
                            ->action(function (Venue $record): void {
                                $team = VenueResource::currentTeam();
                                abort_unless($team instanceof Team, 404);

                                $team->setDefaultVenue($record);
                            }),
                    ),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => true)
                    ->disabled(fn (Venue $record): bool => ! (auth()->user()?->can('update', $record) ?? false))
                    ->tooltip(fn (Venue $record): ?string => auth()->user()?->can('update', $record)
                        ? null
                        : __('This venue is shared by more than one team. Contact the site admin to make changes.'))
                    ->authorize(fn (): bool => true),
                Action::make('remove')
                    ->label('Remove from team')
                    ->color(Palette::destructive())
                    ->requiresConfirmation()
                    ->action(function (Venue $record, Component $livewire): void {
                        VenueResource::currentTeam()?->removeVenue($record);

                        RefreshesNavigationChrome::dispatch($livewire);
                    }),
            ]);
    }
}
