<?php

namespace App\Filament\Teams\Resources\Keys\Tables;

use App\Filament\Keys\PassKeyAction;
use App\Filament\Keys\ReturnKeyToCupboardAction;
use App\Filament\Support\Tables\PersonColumn;
use App\Filament\Teams\Resources\Keys\KeyResource;
use App\Models\Key;
use App\Models\Team;
use App\Models\User;
use App\Tours\TourTarget;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class KeysTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            // Same target as Member My keys — PassKeyTour steps are shared.
            ->extraAttributes(TourTarget::attributes('member.keys.list'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Key'))
                    ->searchable(),
                PersonColumn::make('holder.name')
                    ->label(__('Holder'))
                    ->placeholder(__('In the cupboard'))
                    ->memberUrl(),
                TextColumn::make('unlocks')
                    ->label(__('Unlocks'))
                    ->state(fn (Key $record): array => $record->lockNames())
                    ->listWithLineBreaks()
                    ->placeholder('-')
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('holder_id')
                    ->label(__('Holder'))
                    ->relationship(
                        'holder',
                        'name',
                        modifyQueryUsing: function (Builder $query): Builder {
                            /** @var Builder<User> $query */
                            $team = KeyResource::currentTeam();

                            if (! $team instanceof Team) {
                                return $query->whereRaw('0 = 1');
                            }

                            return $query
                                ->where('users.suspended', false)
                                ->whereHas(
                                    'keys',
                                    fn (Builder $keys) => $keys->relevantTo($team),
                                );
                        },
                        hasEmptyOption: true,
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                PassKeyAction::make(),
                ReturnKeyToCupboardAction::make(),
            ])
            ->toolbarActions([]);
    }
}
