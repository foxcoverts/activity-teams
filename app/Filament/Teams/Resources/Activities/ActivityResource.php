<?php

namespace App\Filament\Teams\Resources\Activities;

use App\Filament\Support\RefreshesNavigationChrome;
use App\Filament\Teams\NavigationGroup;
use App\Filament\Teams\Resources\Activities\Pages\ListActivities;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Team;
use App\Models\User;
use App\Support\Palette;
use App\Tours\TourTarget;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Livewire\Component;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Setup;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Activities';

    protected static ?string $modelLabel = 'activity';

    protected static bool $isScopedToTenant = false;

    public static function canViewAny(): bool
    {
        $user = auth()->user();
        $team = static::currentTeam();

        return $user instanceof User
            && $team instanceof Team
            && ($user->manages($team) || $user->isSystemAdmin());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Activity>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Activity> $query */
        $query = parent::getEloquentQuery();
        $team = static::currentTeam();

        if (! $team instanceof Team) {
            return $query->whereRaw('0 = 1');
        }

        return $query
            ->whereHas(
                'teams',
                fn (Builder $teams) => $teams->whereKey($team->getKey()),
            )
            ->with([
                'teams' => fn (BelongsToMany $teams) => $teams->whereKey($team->getKey()),
                'activityAudiences.audience',
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('default_activity')
                    ->label(__('Default'))
                    ->state(fn (Activity $record): string => static::currentTeam()?->default_activity_id === $record->getKey()
                        ? __('Default')
                        : __('Set as default'))
                    ->badge(fn (Activity $record): bool => static::currentTeam()?->default_activity_id === $record->getKey())
                    ->color(fn (Activity $record): string|array => static::currentTeam()?->default_activity_id === $record->getKey()
                        ? Palette::positive()
                        : 'primary')
                    ->extraAttributes(fn (Activity $record): array => static::currentTeam()?->default_activity_id === $record->getKey()
                        ? TourTarget::attributes('teams.activities.set-default')
                        : [
                            'class' => 'team-default-action',
                            ...TourTarget::attributes('teams.activities.set-default'),
                        ])
                    ->disabledClick(fn (Activity $record): bool => static::currentTeam()?->default_activity_id === $record->getKey())
                    ->action(
                        Action::make('setDefault')
                            ->label('Set as default')
                            ->color('primary')
                            ->authorize(fn (): bool => static::canViewAny())
                            ->visible(fn (Activity $record): bool => static::currentTeam()?->default_activity_id !== $record->getKey())
                            ->action(function (Activity $record): void {
                                $team = static::currentTeam();
                                abort_unless($team instanceof Team, 404);

                                $team->setDefaultActivity($record);
                            }),
                    ),
                TextColumn::make('default_audience')
                    ->label(__('Default audience'))
                    ->state(function (Activity $record): string {
                        $default = self::defaultAudience($record);

                        if ($default instanceof Audience) {
                            return $default->name;
                        }

                        return $record->activityAudiences->isEmpty()
                            ? __('None')
                            : __('Set default audience');
                    })
                    ->extraAttributes(TourTarget::attributes('teams.activities.default-audience'))
                    ->disabledClick(fn (Activity $record): bool => $record->activityAudiences->isEmpty())
                    ->action(
                        Action::make('setDefaultAudience')
                            ->label(__('Default audience'))
                            ->modalHeading(__('Default audience'))
                            ->modalIcon(Heroicon::OutlinedMegaphone)
                            ->authorize(fn (): bool => static::canViewAny())
                            ->visible(fn (Activity $record): bool => $record->activityAudiences->isNotEmpty())
                            ->fillForm(fn (Activity $record): array => [
                                'default_audience_id' => self::defaultAudience($record)?->getKey(),
                            ])
                            ->schema([
                                Select::make('default_audience_id')
                                    ->label(__('Default audience'))
                                    ->options(fn (Activity $record): array => $record->activityAudiences
                                        ->sortBy(fn ($pairing) => $pairing->audience?->name)
                                        ->mapWithKeys(fn ($pairing): array => [
                                            (string) $pairing->audience_id => (string) $pairing->audience?->name,
                                        ])
                                        ->all())
                                    ->placeholder(__('None')),
                            ])
                            ->action(function (Activity $record, array $data): void {
                                $team = static::currentTeam();
                                abort_unless($team instanceof Team, 404);

                                $audienceId = $data['default_audience_id'] ?? null;
                                $audience = filled($audienceId)
                                    ? Audience::query()->find($audienceId)
                                    : null;

                                $team->setDefaultAudience($record, $audience instanceof Audience ? $audience : null);
                            }),
                    ),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label('Remove from team')
                    ->color(Palette::destructive())
                    ->requiresConfirmation()
                    ->action(function (Activity $record, Component $livewire): void {
                        static::currentTeam()?->removeActivity($record);

                        RefreshesNavigationChrome::dispatch($livewire);
                    }),
            ]);
    }

    /**
     * @return PageRegistration[]
     */
    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
        ];
    }

    public static function currentTeam(): ?Team
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Team ? $tenant : null;
    }

    private static function defaultAudience(Activity $activity): ?Audience
    {
        $team = static::currentTeam();

        return $team instanceof Team ? $team->defaultAudienceFor($activity) : null;
    }
}
