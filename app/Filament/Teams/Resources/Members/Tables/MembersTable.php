<?php

namespace App\Filament\Teams\Resources\Members\Tables;

use App\Enums\AccountStatus;
use App\Enums\MembershipRole;
use App\Filament\Support\Tables\AccountStatusFilter;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Support\Tables\PersonColumn;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Models\Lock;
use App\Models\Team;
use App\Models\User;
use App\Support\Palette;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                PersonColumn::make('name')
                    ->searchable(),
                TextColumn::make('membership_role')
                    ->label(__('Role'))
                    ->badge()
                    ->state(fn (User $record): ?MembershipRole => MemberResource::roleOnCurrentTeam($record)),
                TextColumn::make('status')
                    ->state(fn (User $record): AccountStatus => $record->status())
                    ->badge(),
                TextColumn::make('keys')
                    ->label(__('Keys'))
                    ->badge()
                    ->icon(Heroicon::OutlinedKey)
                    ->state(fn (User $record): ?string => $record->namesOfOpenedLocks(MemberResource::teamLocks()) === []
                        ? null
                        : __('Key holder'))
                    ->color(fn (?string $state): array => filled($state) ? Palette::positive() : Palette::neutral())
                    ->action(MemberResource::heldKeysAction())
                    ->disabledClick(fn (?string $state): bool => blank($state))
                    ->visible(fn (): bool => MemberResource::teamLocks()->isNotEmpty()),
            ])
            ->filters([
                EnumSelectFilter::make('role')
                    ->options(MembershipRole::class)
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        $role = is_string($value) ? MembershipRole::tryFrom($value) : null;
                        $team = MemberResource::currentTeam();

                        if ($role === null || ! $team instanceof Team) {
                            return $query;
                        }

                        return $query->whereHas('teams', fn (Builder $teams): Builder => $teams
                            ->whereKey($team->getKey())
                            ->where('team_user.role', $role));
                    }),
                AccountStatusFilter::make(),
                Filter::make('not_accepted')
                    ->label(__('Not yet accepted'))
                    ->query(fn (Builder $query): Builder => $query->whereNull('users.email')->whereNull('users.deleted_at')),
                Filter::make('email_bounced')
                    ->label(__('Email bounced'))
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('users.email_bounced_at')),
                SelectFilter::make('key')
                    ->label(__('Locks'))
                    ->options(fn (): array => MemberResource::teamLocks()->pluck('name', 'id')->all())
                    ->query(function (Builder $query, array $data): Builder {
                        /** @var Builder<User> $query */
                        $keyId = $data['value'] ?? null;

                        if (blank($keyId)) {
                            return $query;
                        }

                        $key = Lock::query()->find($keyId);

                        if (! $key instanceof Lock) {
                            return $query;
                        }

                        return $query->holding($key);
                    })
                    ->visible(fn (): bool => MemberResource::teamLocks()->isNotEmpty()),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    MemberResource::invitationActions(asButton: false),
                    MemberResource::changeRoleAction(),
                    MemberResource::removeFromTeamAction(),
                ]),
            ]);
    }
}
