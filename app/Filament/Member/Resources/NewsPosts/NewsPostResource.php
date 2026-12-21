<?php

namespace App\Filament\Member\Resources\NewsPosts;

use App\Filament\Member\Resources\NewsPosts\Pages\ListNewsPosts;
use App\Filament\NewsPosts\SearchesNewsPostsGlobally;
use App\Filament\Support\GlobalSearchDetail;
use App\Models\NewsPost;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class NewsPostResource extends Resource
{
    use SearchesNewsPostsGlobally;

    protected static ?string $model = NewsPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'News';

    protected static ?string $modelLabel = 'Post';

    protected static ?string $pluralModelLabel = 'News';

    protected static ?string $slug = 'news';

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

    /**
     * @return Builder<NewsPost>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        /** @var Builder<NewsPost> $query */
        $query = parent::getEloquentQuery();

        return $query
            ->with(['team', 'author'])
            ->when(
                $user instanceof User,
                fn (Builder $query): Builder => $query->forUser($user)->live(),
                fn (Builder $query): Builder => $query->whereRaw('0 = 1'),
            );
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        if (! $record instanceof NewsPost || ! static::canView($record)) {
            return null;
        }

        return $record->memberUrl();
    }

    /**
     * @return list<HtmlString>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof NewsPost) {
            return [];
        }

        $record->loadMissing('team');

        return GlobalSearchDetail::withTeam([], $record->team);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('published_at', 'desc');
    }

    /**
     * @return PageRegistration[]
     */
    public static function getPages(): array
    {
        return [
            'index' => ListNewsPosts::route('/'),
        ];
    }
}
