<?php

declare(strict_types=1);

namespace App\Filament\NewsPosts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait SearchesNewsPostsGlobally
{
    /**
     * Newest published posts first; drafts without a publish time sink.
     *
     * @param  Builder<Model>  $query
     */
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $query->reorder()
            ->orderByRaw('case when news_posts.published_at is null then 1 else 0 end')
            ->latest('news_posts.published_at');
    }
}
