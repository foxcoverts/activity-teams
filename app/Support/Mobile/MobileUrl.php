<?php

namespace App\Support\Mobile;

use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Filament\Member\Resources\Keys\KeyResource;
use App\Filament\Member\Resources\NewsPosts\NewsPostResource;
use App\Filament\Member\Resources\Qualifications\QualificationResource;
use App\Filament\Member\Resources\Tasks\TaskResource;
use App\Models\Booking;
use App\Models\NewsPost;
use App\Models\Task;

/**
 * Filament (and other internal) URLs ↔ `/m` routes.
 * Expand mappings as each native screen ships; do not add one-off redirects.
 */
final class MobileUrl
{
    /**
     * @var list<string>
     */
    private const array BOOKING_FILAMENT_SEGMENTS = [
        'create',
    ];

    public static function booking(Booking $booking): string
    {
        return route('mobile.booking', $booking);
    }

    public static function bookings(): string
    {
        return route('mobile.bookings');
    }

    public static function filamentBooking(Booking $booking): string
    {
        return BookingResource::viewUrl($booking);
    }

    /**
     * Leave `/m` for a Filament page, remembering the full-site choice (sticky) on the way.
     */
    public static function fullSite(string $url): string
    {
        $target = self::internalTarget($url);

        return $target === null
            ? route('mobile.full-site')
            : route('mobile.full-site', ['to' => $target]);
    }

    /**
     * A same-origin path (with query) safe to redirect to, or null for anything external.
     */
    public static function internalTarget(?string $url): ?string
    {
        if ($url === null || $url === '' || str_starts_with($url, '//') || str_contains($url, '\\')) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false) {
            return null;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            $appHost = self::appHost();
            $host = $parts['host'] ?? null;
            $scheme = strtolower($parts['scheme'] ?? '');

            if (! is_string($host) || $appHost === null || strcasecmp($host, $appHost) !== 0 || ! in_array($scheme, ['http', 'https'], true)) {
                return null;
            }
        }

        $path = $parts['path'] ?? '/';

        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        return isset($parts['query']) ? $path.'?'.$parts['query'] : $path;
    }

    /**
     * Prefer the `/m` equivalent when mapped; otherwise keep the original URL.
     * Expand mappings as native screens ship — callers should not hard-code destinations.
     */
    public static function preferMobile(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return self::toMobile($url) ?? $url;
    }

    /**
     * Whether preferMobile() rewrote the URL onto `/m`.
     */
    public static function isMobileDestination(?string $url): bool
    {
        $preferred = self::preferMobile($url);

        if ($preferred === null) {
            return false;
        }

        $path = self::internalPath($preferred);

        return $path !== null && self::isMobilePath($path);
    }

    /**
     * Map an internal Filament (or absolute same-origin) URL to `/m`, or null if unmapped.
     */
    public static function toMobile(?string $url): ?string
    {
        $path = self::internalPath($url);

        if ($path === null || self::isMobilePath($path)) {
            return null;
        }

        if (preg_match('#^/teams/[^/]+/bookings/([^/]+)$#', $path, $matches) === 1) {
            $segment = $matches[1];

            if (in_array($segment, self::BOOKING_FILAMENT_SEGMENTS, true)) {
                return null;
            }

            return self::withCommentQuery('/m/bookings/'.$segment, $url);
        }

        if (preg_match('#^/teams/[^/]+/bookings$#', $path) === 1) {
            return '/m/bookings';
        }

        if (preg_match('#^/inbox/([^/]+)$#', $path, $matches) === 1) {
            return '/m/inbox/'.$matches[1];
        }

        if (preg_match('#^/teams/([^/]+)/news/([^/]+)$#', $path, $matches) === 1) {
            return $matches[2] === 'create' ? null : '/m/news/'.$matches[1].'/'.$matches[2];
        }

        if (preg_match('#^/teams/[^/]+/tasks/([^/]+)$#', $path, $matches) === 1) {
            return $matches[1] === 'create' ? null : self::withCommentQuery('/m/tasks/'.$matches[1], $url);
        }

        if (preg_match('#^/keys/([^/]+)$#', $path, $matches) === 1) {
            return '/m/keys/'.$matches[1];
        }

        if (preg_match('#^/qualifications(/[^/]+)?$#', $path) === 1) {
            return '/m/qualifications';
        }

        return match ($path) {
            '/dashboard' => '/m',
            '/bookings' => '/m/bookings',
            '/inbox' => '/m/inbox',
            '/news' => '/m/news',
            '/keys' => '/m/keys',
            '/tasks' => '/m/tasks',
            default => null,
        };
    }

    /**
     * Map a `/m` URL back to Filament when a reverse exists, or null if unmapped.
     */
    public static function toFilament(?string $url): ?string
    {
        $path = self::internalPath($url);

        if ($path === null || ! self::isMobilePath($path)) {
            return null;
        }

        if (preg_match('#^/m/bookings/([^/]+)$#', $path, $matches) === 1) {
            $booking = Booking::with('team')->find($matches[1]);

            if ($booking === null || $booking->team === null) {
                return null;
            }

            return self::filamentBooking($booking);
        }

        if (preg_match('#^/m/news/([^/]+)/([^/]+)$#', $path, $matches) === 1) {
            return NewsPost::query()
                ->whereRelation('team', 'slug', $matches[1])
                ->where('slug', $matches[2])
                ->with('team')
                ->first()
                ?->memberUrl();
        }

        if (preg_match('#^/m/keys/([^/]+)$#', $path, $matches) === 1) {
            return KeyResource::getUrl('view', ['record' => $matches[1]], panel: 'member');
        }

        if (preg_match('#^/m/tasks/([^/]+)$#', $path, $matches) === 1) {
            $task = Task::with('team')->find($matches[1]);

            return $task instanceof Task ? TaskResource::viewUrl($task) : null;
        }

        return match ($path) {
            '/m/bookings' => BookingResource::getUrl(panel: 'member'),
            '/m/keys' => KeyResource::getUrl(panel: 'member'),
            '/m/news' => NewsPostResource::getUrl(panel: 'member'),
            '/m/qualifications' => QualificationResource::getUrl(panel: 'member'),
            '/m/tasks' => TaskResource::getUrl(panel: 'member'),
            default => null,
        };
    }

    /**
     * Rewrite mapped internal hrefs in HTML (markdown bodies, etc.) to `/m`.
     */
    public static function rewriteHtml(string $html): string
    {
        $rewritten = preg_replace_callback(
            '/\bhref=("|\')([^"\']*)\1/i',
            function (array $matches): string {
                $mobile = self::toMobile($matches[2]);

                if ($mobile === null) {
                    return $matches[0];
                }

                return 'href='.$matches[1].$mobile.$matches[1];
            },
            $html,
        );

        return is_string($rewritten) ? $rewritten : $html;
    }

    /**
     * Keep a `comment` query so inbox and mail links still highlight that row on `/m`.
     */
    private static function withCommentQuery(string $mobile, ?string $url): string
    {
        $comment = self::queryValue($url, 'comment');

        return $comment === null ? $mobile : $mobile.'?comment='.rawurlencode($comment);
    }

    private static function queryValue(?string $url, string $key): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $query = parse_url($url, PHP_URL_QUERY);

        if (! is_string($query) || $query === '') {
            return null;
        }

        parse_str($query, $params);
        $value = $params[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function isMobilePath(string $path): bool
    {
        return $path === '/m' || str_starts_with($path, '/m/');
    }

    private static function internalPath(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        if (str_starts_with($url, '#') || str_starts_with($url, 'mailto:') || str_starts_with($url, 'tel:')) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return self::normalisePath(parse_url($url, PHP_URL_PATH) ?: $url);
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['path'])) {
            return null;
        }

        $host = $parts['host'] ?? null;

        if (is_string($host) && $host !== '') {
            $appHost = self::appHost();

            if ($appHost === null || strcasecmp($host, $appHost) !== 0) {
                return null;
            }
        }

        return self::normalisePath($parts['path']);
    }

    private static function appHost(): ?string
    {
        if (! function_exists('config') || ! app()->bound('config')) {
            return null;
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }

    private static function normalisePath(string $path): string
    {
        if ($path === '/') {
            return '/';
        }

        return rtrim($path, '/') ?: '/';
    }
}
