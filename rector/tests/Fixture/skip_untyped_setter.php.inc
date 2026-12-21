<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class UntypedSetter extends Model
{
    protected function label(): Attribute
    {
        return Attribute::make(
            get: fn (): string => 'label',
            set: fn ($value) => ['label' => $value],
        );
    }
}
