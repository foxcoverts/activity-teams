<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Shared Team resolution for Team Column / Entry / Select / Filter / Stack.
 */
final class TeamIdentity
{
    /**
     * @param  Model|array<string, mixed>|null  $record
     */
    public static function resolve(mixed $state, Model|array|null $record = null, ?Model $relatedRecord = null): ?Team
    {
        if ($state instanceof Team) {
            return $state;
        }

        if ($relatedRecord instanceof Team) {
            return $relatedRecord;
        }

        if ($record instanceof Team) {
            return $record;
        }

        return null;
    }

    public static function resolveId(mixed $id): ?Team
    {
        if ($id instanceof Team) {
            return $id;
        }

        if (blank($id)) {
            return null;
        }

        return Team::query()->whereKey($id)->first();
    }

    public static function optionLabel(Team $team): string
    {
        return AvatarOption::label($team, $team->name, circular: false);
    }

    /**
     * @param  list<int|string>  $ids
     * @return Collection<string, Team>
     */
    public static function findMany(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return Team::query()
            ->whereKey($ids)
            ->get()
            ->keyBy(fn (Team $team): string => (string) $team->getKey());
    }
}
