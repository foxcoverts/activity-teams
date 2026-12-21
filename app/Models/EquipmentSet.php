<?php

namespace App\Models;

use Database\Factories\EquipmentSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $team_id
 * @property string $equipment_set_group_id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Activity> $activities
 * @property-read int|null $activities_count
 * @property-read EquipmentSetGroup|null $equipmentSetGroup
 * @property-read Team|null $team
 *
 * @method static \Database\Factories\EquipmentSetFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EquipmentSet newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EquipmentSet newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EquipmentSet query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'team_id',
    'equipment_set_group_id',
    'name',
])]
class EquipmentSet extends Model
{
    /** @use HasFactory<EquipmentSetFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<EquipmentSetGroup, $this>
     */
    public function equipmentSetGroup(): BelongsTo
    {
        return $this->belongsTo(EquipmentSetGroup::class);
    }

    /**
     * @return BelongsToMany<Activity, $this, Pivot>
     */
    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class);
    }
}
