<?php

namespace App\Http\Middleware;

use App\Filament\Support\MultiFactor;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Illuminate\Http\Request;

/**
 * Filament fixes whether two-factor is required when routes register, so the Admin panel always
 * registers this middleware and the config decides per request.
 */
class RequireAdminTwoFactor extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! MultiFactor::isRequiredForAdmin()) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
