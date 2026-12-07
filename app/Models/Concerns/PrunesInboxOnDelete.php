<?php

namespace App\Models\Concerns;

use App\Support\PruneUnreachableInbox;
use Illuminate\Database\Eloquent\Model;

trait PrunesInboxOnDelete
{
    public static function bootPrunesInboxOnDelete(): void
    {
        static::deleted(function (Model $model): void {
            PruneUnreachableInbox::forModel($model);
        });
    }
}
