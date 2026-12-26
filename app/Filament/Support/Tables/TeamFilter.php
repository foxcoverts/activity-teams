<?php

declare(strict_types=1);

namespace App\Filament\Support\Tables;

use App\Filament\Support\Forms\TeamSelect;
use App\Filament\Support\TeamIdentity;
use App\Models\Team;

class TeamFilter extends AvatarSelectFilter
{
    protected function avatarSelectClass(): string
    {
        return TeamSelect::class;
    }

    protected function avatarIndicatorLabel(mixed $value): ?string
    {
        $team = TeamIdentity::resolveId($value);

        return $team instanceof Team ? $team->name : null;
    }
}
