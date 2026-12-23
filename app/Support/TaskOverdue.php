<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;

final class TaskOverdue
{
    /**
     * An open task whose due time has passed and has not had its overdue notice yet.
     */
    public static function needsNotice(
        ?CarbonInterface $dueAt,
        bool $isClosed,
        ?CarbonInterface $notifiedAt,
        CarbonInterface $now,
    ): bool {
        if ($isClosed || ! $dueAt instanceof CarbonInterface || $notifiedAt instanceof CarbonInterface) {
            return false;
        }

        return $dueAt->lessThanOrEqualTo($now);
    }

    /**
     * Whether a changed due time allows another overdue notice. Moving to another
     * past time, or clearing the due time, keeps the earlier notice as the only one.
     */
    public static function rearmsNotice(?CarbonInterface $newDueAt, CarbonInterface $now): bool
    {
        return $newDueAt instanceof CarbonInterface && $newDueAt->greaterThan($now);
    }
}
