<?php

namespace App\Filament\Member\Resources\NewsPosts\Pages;

use App\Filament\Member\Resources\NewsPosts\NewsPostResource;
use App\Filament\Teams\Resources\NewsPosts\Pages\ListNewsPosts as ListTeamsNewsPosts;
use App\Models\NewsPost;
use Filament\Resources\Pages\ListRecords;

class ListNewsPosts extends ListRecords
{
    protected static string $resource = NewsPostResource::class;

    protected static ?string $title = 'News';

    protected string $view = 'filament.resources.news-posts.list-news-posts';

    public function teamNewsUrl(NewsPost $record): string
    {
        return ListTeamsNewsPosts::getUrl([], panel: 'teams', tenant: $record->team);
    }
}
