<?php

namespace App\Models;

use App\Tours\Contracts\Tour;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * Virtual Filament record for a Help tour. Never persisted — constructed from
 * TourRegistry. ViewHelp keeps the tour key as a string in Livewire state so
 * ModelSynth does not try to SELECT from a help_topics table.
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HelpTopic newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HelpTopic newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|HelpTopic query()
 *
 * @mixin \Eloquent
 */
#[Unguarded]
class HelpTopic extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    public static function fromTour(Tour $tour): self
    {
        $topic = new self;
        $topic->forceFill([
            'id' => $tour->key(),
            'label' => $tour->label(),
        ]);
        $topic->exists = true;
        $topic->syncOriginal();

        return $topic;
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }
}
