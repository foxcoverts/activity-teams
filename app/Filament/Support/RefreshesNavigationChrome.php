<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Livewire\Component;

final class RefreshesNavigationChrome
{
    public static function dispatch(?Component $livewire): void
    {
        if (! $livewire instanceof Component) {
            return;
        }

        $livewire->dispatch('refresh-sidebar');
        $livewire->dispatch('refresh-topbar');
    }
}
