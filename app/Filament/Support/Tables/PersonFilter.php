<?php

namespace App\Filament\Support\Tables;

use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Support\Person;
use App\Models\User;

class PersonFilter extends AvatarSelectFilter
{
    protected function avatarSelectClass(): string
    {
        return PersonSelect::class;
    }

    protected function avatarIndicatorLabel(mixed $value): ?string
    {
        $person = Person::resolveId($value);

        return $person instanceof User ? $person->name : null;
    }
}
