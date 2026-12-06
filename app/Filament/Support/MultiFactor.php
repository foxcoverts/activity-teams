<?php

namespace App\Filament\Support;

use App\Notifications\EmailAuthenticationCodeNotification;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;

/**
 * Two-factor providers shared by the panels: an authenticator app (with recovery codes) and emailed codes.
 */
final class MultiFactor
{
    /**
     * @return list<MultiFactorAuthenticationProvider>
     */
    public static function providers(): array
    {
        return [
            AppAuthentication::make()
                ->recoverable()
                ->brandName(config('app.name')),
            EmailAuthentication::make()
                ->codeNotification(EmailAuthenticationCodeNotification::class),
        ];
    }

    public static function isRequiredForAdmin(): bool
    {
        return (bool) config('auth.admin_requires_two_factor');
    }
}
