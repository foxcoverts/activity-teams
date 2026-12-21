<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Builds the OTP-Token email header from draft-goto-otp-token, which binds a one-time code to the origin that asks for it.
 */
final class OtpTokenHeader
{
    public const string NAME = 'OTP-Token';

    /**
     * Returns the header value for a code, or null when the code or the app origin cannot be used.
     */
    public static function headerValue(string $code, string $appUrl): ?string
    {
        $origin = self::origin($appUrl);

        if ($origin === null || preg_match('/^[A-Za-z0-9]+$/', $code) !== 1) {
            return null;
        }

        return '"'.$code.'"; origin="'.$origin.'"';
    }

    /**
     * Returns the canonical ASCII origin (lowercase, default port omitted) or null when the draft does not allow it.
     */
    public static function origin(string $url): ?string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if (! in_array($scheme, ['http', 'https'], true) || preg_match('/^[\x21-\x7E]+$/', $host) !== 1) {
            return null;
        }

        if ($scheme === 'http' && ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            return null;
        }

        $origin = $scheme.'://'.$host;
        $port = $parts['port'] ?? null;

        if ($port !== null && $port !== ($scheme === 'https' ? 443 : 80)) {
            $origin .= ':'.$port;
        }

        return $origin;
    }
}
