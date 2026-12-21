<?php

namespace App\Support;

use Spatie\Activitylog\Models\Activity;

/**
 * Typed reads of an activity's recorded attribute changes.
 */
final class ActivityChanges
{
    /**
     * @return array<string, mixed>
     */
    public static function attributes(Activity $activity): array
    {
        return self::section($activity, 'attributes');
    }

    /**
     * @return array<string, mixed>
     */
    public static function old(Activity $activity): array
    {
        return self::section($activity, 'old');
    }

    /**
     * @return array<string, mixed>
     */
    private static function section(Activity $activity, string $key): array
    {
        $section = $activity->attribute_changes?->get($key);

        return is_array($section) ? $section : [];
    }
}
