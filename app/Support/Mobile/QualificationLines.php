<?php

namespace App\Support\Mobile;

use App\Models\Qualification;
use App\Models\User;
use App\Support\BookingPeople;
use Carbon\CarbonInterface;

/**
 * Qualification card lines for `/m` (person screen and the viewer's own list).
 */
final class QualificationLines
{
    /**
     * @return array<string, mixed>
     */
    public static function line(Qualification $qualification, ?CarbonInterface $asOf = null): array
    {
        return self::forMobile(BookingPeople::qualificationLine($qualification, $asOf));
    }

    /**
     * Swap Filament's semantic text colours for the Zinc-based `/m` palette.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public static function forMobile(array $line): array
    {
        $line['expires_class'] = match ($line['expires_class'] ?? '') {
            'text-success-600 dark:text-success-400' => 'text-emerald-600 dark:text-emerald-400',
            'text-warning-600 dark:text-warning-400' => 'text-amber-600 dark:text-amber-400',
            'text-danger-600 dark:text-danger-400' => 'text-red-600 dark:text-red-400',
            default => 'text-zinc-500 dark:text-zinc-400',
        };

        return $line;
    }

    /**
     * The viewer's own qualifications: current (soonest expiry first, never-expiring last), then expired (most recent first).
     *
     * @return array{current: list<array<string, mixed>>, expired: list<array<string, mixed>>}
     */
    public static function forUser(User $user): array
    {
        [$expired, $current] = $user->qualifications()
            ->get()
            ->partition(fn (Qualification $qualification): bool => $qualification->isExpired());

        return [
            'current' => $current
                ->sortBy([
                    fn (Qualification $a, Qualification $b): int => ($a->expires_on === null) <=> ($b->expires_on === null),
                    fn (Qualification $a, Qualification $b): int => ($a->expires_on?->getTimestamp() ?? 0) <=> ($b->expires_on?->getTimestamp() ?? 0),
                ])
                ->map(fn (Qualification $qualification): array => self::line($qualification))
                ->values()
                ->all(),
            'expired' => $expired
                ->sortByDesc(fn (Qualification $qualification): int => $qualification->expires_on?->getTimestamp() ?? 0)
                ->map(fn (Qualification $qualification): array => self::line($qualification))
                ->values()
                ->all(),
        ];
    }
}
