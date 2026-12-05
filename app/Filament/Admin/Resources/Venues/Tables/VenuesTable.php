<?php

namespace App\Filament\Admin\Resources\Venues\Tables;

use App\Models\Venue;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                TextColumn::make('requires_centre_qualifications')
                    ->label(__('Centre quals'))
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Yes') : __('No')),
                TextColumn::make('teams_count')
                    ->counts('teams')
                    ->label(__('Teams')),
            ])
            ->filters([
                Filter::make('without_team')
                    ->label(__('Not on a team'))
                    ->query(fn (Builder $query): Builder => $query->whereDoesntHave('teams')),
                Filter::make('requires_centre_qualifications')
                    ->label(__('Requires centre qualifications'))
                    ->query(fn (Builder $query): Builder => $query->where('requires_centre_qualifications', true)),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
