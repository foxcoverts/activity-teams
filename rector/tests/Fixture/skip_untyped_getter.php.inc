<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class UntypedGetter extends Model
{
    protected function shout(): Attribute
    {
        return Attribute::get(fn () => strtoupper((string) $this->name));
    }
}

