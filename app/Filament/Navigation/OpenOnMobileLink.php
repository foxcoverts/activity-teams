<?php

namespace App\Filament\Navigation;

use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\PhoneUserAgent;
use Illuminate\Http\Request;

/**
 * Panel footer link from a Filament page to its `/m` equivalent on phones. Driven by the
 * equivalence map, so pages pick it up as soon as `MobileUrl::toMobile()` maps them.
 */
class OpenOnMobileLink
{
    public static function url(Request $request): ?string
    {
        if (! PhoneUserAgent::matches($request->userAgent())) {
            return null;
        }

        return MobileUrl::toMobile('/'.ltrim($request->path(), '/'));
    }

    public static function render(): string
    {
        $url = self::url(request());

        return $url === null ? '' : view('filament.navigation.open-on-mobile', ['url' => $url])->render();
    }
}
