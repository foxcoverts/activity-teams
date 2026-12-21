<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Mobile\PhoneUserAgent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneUserAgentTest extends TestCase
{
    #[DataProvider('userAgents')]
    public function test_matches_phones_only(?string $userAgent, bool $isPhone): void
    {
        $this->assertSame($isPhone, PhoneUserAgent::matches($userAgent));
    }

    /**
     * @return array<string, array{0: ?string, 1: bool}>
     */
    public static function userAgents(): array
    {
        return [
            'iPhone Safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Mobile/15E148 Safari/604.1', true],
            'Android phone Chrome' => ['Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', true],
            'Android phone Firefox' => ['Mozilla/5.0 (Android 15; Mobile; rv:133.0) Gecko/133.0 Firefox/133.0', true],
            'Android tablet' => ['Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', false],
            'iPad mobile mode' => ['Mozilla/5.0 (iPad; CPU OS 18_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Mobile/15E148 Safari/604.1', false],
            'desktop Safari' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Safari/605.1.15', false],
            'missing' => [null, false],
        ];
    }
}
