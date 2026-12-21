<?php

namespace App\Rector\Tests\Fixture;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class ExistingGenerics extends Model
{
    /**
     * @return Attribute<non-empty-string, never>
     */
    protected function label(): Attribute
    {
        return Attribute::make(get: fn (): string => 'label');
    }
}
