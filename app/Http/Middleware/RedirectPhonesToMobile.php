<?php

namespace App\Http\Middleware;

use App\Support\Mobile\MobileUrl;
use App\Support\Mobile\PhoneUserAgent;
use App\Support\Mobile\StickyFullSite;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Behind `mobile.auto_switch`: send phones from a mapped Filament page to its `/m`
 * equivalent, unless the member chose View full site.
 */
class RedirectPhonesToMobile
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldSwitch($request)) {
            return $next($request);
        }

        $target = MobileUrl::toMobile('/'.ltrim($request->path(), '/'));

        return $target === null ? $next($request) : redirect()->to($target);
    }

    private function shouldSwitch(Request $request): bool
    {
        return config('mobile.auto_switch') === true
            && $request->isMethod('GET')
            && ! $request->expectsJson()
            && PhoneUserAgent::matches($request->userAgent())
            && ! StickyFullSite::enabled();
    }
}
