<?php

namespace App\Http\Middleware;

use App\Support\Mobile\StickyFullSite;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening `/m` clears View full site sticky so a later auto-switch can apply again.
 */
class ClearStickyFullSite
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        StickyFullSite::clear();

        return $next($request);
    }
}
