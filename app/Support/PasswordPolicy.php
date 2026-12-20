<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Length plus a breached-password check, without composition rules.
 */
final class PasswordPolicy
{
    public const int STRICT_MIN = 12;

    public const int RELAXED_MIN = 8;

    public static function minimumLength(string $environment): int
    {
        return SecurityEnvironment::isRelaxed($environment) ? self::RELAXED_MIN : self::STRICT_MIN;
    }

    public static function checksBreachedPasswords(string $environment): bool
    {
        return ! SecurityEnvironment::isRelaxed($environment);
    }

    public static function helperText(string $environment): string
    {
        $length = __('Use at least :count characters.', ['count' => self::minimumLength($environment)]);

        if (! self::checksBreachedPasswords($environment)) {
            return $length;
        }

        return $length.' '.__('Passwords that have appeared in known data breaches are not accepted.');
    }

    public static function rule(string $environment): Password
    {
        $rule = Password::min(self::minimumLength($environment));

        return self::checksBreachedPasswords($environment) ? $rule->uncompromised() : $rule;
    }
}
