<?php

declare(strict_types=1);

namespace App\Filament\Navigation;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Filament → `/m` entry (in icon). Cleared sticky when `/m` loads.
 */
class OpenAppMenuItem
{
    public static function make(): Action
    {
        return Action::make('openApp')
            ->label(__('Open app'))
            ->icon(Heroicon::OutlinedArrowLeftEndOnRectangle)
            ->url(fn (): string => route('mobile.home'))
            ->sort(-1);
    }
}
