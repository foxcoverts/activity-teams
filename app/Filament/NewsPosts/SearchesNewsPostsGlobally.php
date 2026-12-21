<?php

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
        $published = $query->getModel()->qualifyColumn('published_at');

        $query->reorder()
            ->orderByRaw("case when {$published} is null then 1 else 0 end")
            ->orderByDesc($published);
    }
}
