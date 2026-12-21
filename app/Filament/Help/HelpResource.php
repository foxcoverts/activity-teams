<?php

namespace App\Filament\Help;

use App\Filament\Help\Pages\ListHelp;
use App\Filament\Help\Pages\ViewHelp;
use App\Models\HelpTopic;
use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourNavigator;
use App\Tours\TourRegistry;
use BackedEnum;
use Closure;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LogicException;
use UnitEnum;

class HelpResource extends Resource
{
    protected static ?string $model = HelpTopic::class;

    protected static ?string $slug = 'help';

    protected static ?string $modelLabel = 'Help';

    protected static ?string $pluralModelLabel = 'Help';

    protected static ?string $navigationLabel = 'Help';

    protected static ?string $recordTitleAttribute = 'label';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static bool $isGloballySearchable = true;

    protected static bool $isScopedToTenant = false;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user() instanceof User;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        $tour = resolve(TourRegistry::class)->find((string) $record->getKey());

        return $tour instanceof Tour && $tour->isOffered($user);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['label'];
    }

    /**
     * @return Collection<int, GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): Collection
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return collect();
        }

        $navigator = resolve(TourNavigator::class);
        $limit = static::getGlobalSearchResultsLimit();

        return resolve(TourRegistry::class)
            ->all()
            ->filter(fn (Tour $tour): bool => $tour->isOffered($user) && $navigator->matchesSearch($tour, $search))
            ->take($limit)
            ->map(function (Tour $tour): ?GlobalSearchResult {
                $url = static::getUrl('view', ['record' => $tour->key()]);

                if (blank($url)) {
                    return null;
                }

                return new GlobalSearchResult(
                    title: $tour->label(),
                    url: $url,
                    details: [],
                );
            })
            ->filter()
            ->values();
    }

    public static function getEloquentQuery(): Builder
    {
        throw new LogicException('Help topics are resolved from TourRegistry, not the database.');
    }

    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        $tour = resolve(TourRegistry::class)->find((string) $key);

        if ($tour === null) {
            return null;
        }

        $user = auth()->user();

        if (! $user instanceof User || ! $tour->isOffered($user)) {
            abort(403);
        }

        return HelpTopic::fromTour($tour);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListHelp::route('/'),
            'view' => ViewHelp::route('/{record}'),
        ];
    }
}
