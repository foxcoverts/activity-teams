<?php

declare(strict_types=1);

namespace App\Filament\Teams\Resources\NewsPosts\Pages;

use App\Filament\Teams\Resources\NewsPosts\NewsPostResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListNewsPosts extends ListRecords
{
    protected static string $resource = NewsPostResource::class;

    protected string $view = 'filament.resources.news-posts.list-news-posts';

    /**
     * @return CreateAction[]
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
