<?php

declare(strict_types=1);

namespace App\Filament\Member;

use Filament\Support\Contracts\HasLabel;

enum NavigationGroup: string implements HasLabel
{
    case Personal = 'personal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Personal => __('Personal'),
        };
    }
}
