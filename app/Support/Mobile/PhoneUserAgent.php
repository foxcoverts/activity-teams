<?php

declare(strict_types=1);

namespace App\Support\Mobile;

/**
 * Whether a browser user agent is a phone. Tablets stay on the full site: Android
 * tablets omit "Mobi", and iPads in mobile mode still send it, so they are excluded.
 */
final class PhoneUserAgent
{
    public static function matches(?string $userAgent): bool
    {
        if ($userAgent === null || $userAgent === '') {
            return false;
        }

        return str_contains($userAgent, 'Mobi') && ! str_contains($userAgent, 'iPad');
    }
}
