<?php

namespace App\Models;

use Database\Factories\EquipmentSetGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property string $team_id
 * @property string $label
 * @property int $rank
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, EquipmentSet> $equipmentSets
 * @property-read int|null $equipment_sets_count
 * @property-read Team|null $team
 *
 * @method static \Database\Factories\EquipmentSetGroupFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EquipmentSetGroup newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EquipmentSetGroup newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EquipmentSetGroup query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'label',
    'rank',
])]
class EquipmentSetGroup extends Model
{
    /** @use HasFactory<EquipmentSetGroupFactory> */
    use HasFactory;

    use HasUlids;

    public const DEFAULT_LABEL = 'Equipment';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return HasMany<EquipmentSet, $this>
     */
    public function equipmentSets(): HasMany
    {
        return $this->hasMany(EquipmentSet::class);
    }

    public static function ensureDefaultFor(Team $team): self
    {
        $existing = $team->equipmentSetGroups()->orderBy('rank')->first();

        if ($existing instanceof self) {
            return $existing;
        }

        return $team->equipmentSetGroups()->create([
            'label' => self::DEFAULT_LABEL,
            'rank' => 1,
        ]);
    }

    public static function nextRankFor(Team $team): int
    {
        return (int) $team->equipmentSetGroups()->max('rank') + 1;
    }

    public static function renumberForTeam(Team $team): void
    {
        DB::transaction(function () use ($team): void {
            $groups = $team->equipmentSetGroups()
                ->orderBy('rank')
                ->orderBy('label')
                ->get()
                ->values();

            $groups->each(function (self $group, int $index): void {
                $group->forceFill(['rank' => 1_000_000 + $index])->save();
            });

            $groups->each(function (self $group, int $index): void {
                $group->forceFill(['rank' => $index + 1])->save();
            });
        });
    }

    /**
     * @param  list<string>  $orderedIds
     */
    public static function reorderForTeam(Team $team, array $orderedIds): void
    {
        $orderedIds = array_values(array_unique(array_filter($orderedIds, filled(...))));

        if ($orderedIds === []) {
            return;
        }

        DB::transaction(function () use ($team, $orderedIds): void {
            $owned = $team->equipmentSetGroups()
                ->whereKey($orderedIds)
                ->pluck('id')
                ->map(fn (mixed $id): string => (string) $id)
                ->all();

            $ownedLookup = array_flip($owned);

            foreach ($orderedIds as $index => $id) {
                if (! isset($ownedLookup[(string) $id])) {
                    continue;
                }

                $team->equipmentSetGroups()
                    ->whereKey($id)
                    ->update(['rank' => 1_000_000 + $index]);
            }

            self::renumberForTeam($team);
        });
    }

    public function moveUp(): void
    {
        $this->swapWithNeighbour(-1);
    }

    public function moveDown(): void
    {
        $this->swapWithNeighbour(1);
    }

    public function canMoveUp(): bool
    {
        return $this->neighbour(-1) instanceof EquipmentSetGroup;
    }

    public function canMoveDown(): bool
    {
        return $this->neighbour(1) instanceof EquipmentSetGroup;
    }

    public function deleteAndReassign(): void
    {
        $this->loadMissing('team');
        $team = $this->team;

        if (! $team instanceof Team) {
            throw ValidationException::withMessages([
                'label' => __('This group cannot be deleted.'),
            ]);
        }

        DB::transaction(function () use ($team): void {
            $remaining = $team->equipmentSetGroups()
                ->whereKeyNot($this->getKey())
                ->orderBy('rank')
                ->get();

            if ($remaining->isEmpty()) {
                throw ValidationException::withMessages([
                    'label' => __('Keep at least one equipment set group.'),
                ]);
            }

            /** @var self $fallback */
            $fallback = $remaining->first();

            $this->equipmentSets()->update([
                'equipment_set_group_id' => $fallback->getKey(),
            ]);

            $this->delete();

            self::renumberForTeam($team->fresh() ?? $team);
        });
    }

    private function swapWithNeighbour(int $direction): void
    {
        $neighbour = $this->neighbour($direction);

        if (! $neighbour instanceof EquipmentSetGroup) {
            return;
        }

        DB::transaction(function () use ($neighbour): void {
            $currentRank = $this->rank;
            $neighbourRank = $neighbour->rank;

            $this->forceFill(['rank' => 0])->save();
            $neighbour->forceFill(['rank' => $currentRank])->save();
            $this->forceFill(['rank' => $neighbourRank])->save();
        });
    }

    private function neighbour(int $direction): ?self
    {
        $this->loadMissing('team');

        if ($this->team === null) {
            return null;
        }

        /** @var Collection<int, self> $ordered */
        $ordered = $this->team->equipmentSetGroups()->orderBy('rank')->get();
        $index = $ordered->search(fn (self $group): bool => $group->is($this));

        if ($index === false) {
            return null;
        }

        return $ordered->get($index + $direction);
    }
}
