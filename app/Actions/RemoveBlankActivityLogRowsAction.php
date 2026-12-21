<?php

declare(strict_types=1);

namespace App\Actions;

use App\Support\ActivityChanges;
use Spatie\Activitylog\Models\Activity;

class RemoveBlankActivityLogRowsAction
{
    /**
     * Delete auto-logged "updated" rows that have no tracked attribute changes.
     *
     * These appear as blank Recent activity entries (for example sequence-only booking saves).
     */
    public function __invoke(): int
    {
        $deleted = 0;

        Activity::query()
            ->where('event', 'updated')
            ->where('description', 'updated')
            ->orderBy('id')
            ->chunkById(100, function ($activities) use (&$deleted): void {
                $ids = $activities
                    ->filter(fn (Activity $activity): bool => $this->isBlank($activity))
                    ->modelKeys();

                if ($ids === []) {
                    return;
                }

                $deleted += Activity::query()->whereKey($ids)->delete();
            });

        return $deleted;
    }

    private function isBlank(Activity $activity): bool
    {
        $attributes = ActivityChanges::attributes($activity);

        return $attributes === [];
    }
}
