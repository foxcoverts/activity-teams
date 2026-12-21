<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Environments where account security is relaxed so local testing can use simple passwords and skip two-factor.
 * Every other environment, including unknown names, gets the strict rules.
 */
final class SecurityEnvironment
{
    public const array RELAXED = ['local', 'testing'];

    public static function isRelaxed(string $environment): bool
    {
        return in_array($environment, self::RELAXED, true);
    }
}
