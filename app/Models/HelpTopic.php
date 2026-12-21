<?php

namespace App\Models;

use App\Tours\Contracts\Tour;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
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
#[RouteKey('id')]
#[WithoutIncrementing]
#[WithoutTimestamps]
class HelpTopic extends Model
{
    protected $keyType = 'string';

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
}
