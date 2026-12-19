<?php

namespace App\Filament\Teams\Resources\NewsPosts\Filters;

use App\Enums\NewsPostStatus;
use App\Filament\Support\Tables\EnumSelectFilter;
use Illuminate\Database\Eloquent\Builder;

class NewsPostStatusFilter
{
    public static function make(): EnumSelectFilter
    {
        return EnumSelectFilter::make('status')
            ->label(__('Status'))
            ->placeholder(__('Select status'))
            ->options(NewsPostStatus::class)
            ->onlyCases([NewsPostStatus::Draft, NewsPostStatus::Scheduled, NewsPostStatus::Published])
            ->attribute('published_at')
            ->query(function (Builder $query, array $data): Builder {
                return match ($data['value'] ?? null) {
                    NewsPostStatus::Draft->value => $query->whereNull('published_at'),
                    NewsPostStatus::Scheduled->value => $query->whereFuture('published_at'),
                    NewsPostStatus::Published->value => $query->whereNowOrPast('published_at'),
                    default => $query,
                };
            });
    }
}
