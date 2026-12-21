<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use Illuminate\Support\Facades\Session;

/**
 * Remembers that the member chose View full site so Filament→/m auto-switch
 * (when enabled) does not yank them back until they open the app again.
 */
class StickyFullSite
{
    public const SESSION_KEY = 'mobile.sticky_full_site';

    public static function enable(): void
    {
        Session::put(self::SESSION_KEY, true);
    }

    public static function clear(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    public static function enabled(): bool
    {
        return (bool) Session::get(self::SESSION_KEY, false);
    }
}
