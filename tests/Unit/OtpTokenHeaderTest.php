<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\OtpTokenHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OtpTokenHeaderTest extends TestCase
{
    /**
     * @return \Iterator<string, array{string, string|null}>
     */
    public static function origins(): \Iterator
    {
        yield 'https' => ['https://example.com', 'https://example.com'];
        yield 'uppercase host and scheme' => ['HTTPS://Example.COM', 'https://example.com'];
        yield 'default https port dropped' => ['https://example.com:443/', 'https://example.com'];
        yield 'other port kept' => ['https://example.com:8443/account', 'https://example.com:8443'];
        yield 'path and query dropped' => ['https://example.com/login?next=/x', 'https://example.com'];
        yield 'localhost over http' => ['http://localhost:8000', 'http://localhost:8000'];
        yield 'loopback over http' => ['http://127.0.0.1', 'http://127.0.0.1'];
        yield 'remote http refused' => ['http://example.com', null];
        yield 'remote http on a port refused' => ['http://example.com:8080', null];
        yield 'non-web scheme refused' => ['ftp://example.com', null];
        yield 'no host refused' => ['https:///account', null];
        yield 'empty refused' => ['', null];
        yield 'non-ascii host refused' => ['https://bücher.example', null];
    }

    #[DataProvider('origins')]
    public function test_the_origin_is_the_canonical_serialization_or_refused(string $url, ?string $expected): void
    {
        $this->assertSame($expected, OtpTokenHeader::origin($url));
    }

    public function test_the_header_binds_the_code_to_the_origin(): void
    {
        $this->assertSame(
            '"146084"; origin="https://example.com"',
            OtpTokenHeader::headerValue('146084', 'https://example.com/')
        );
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function unusableCodes(): \Iterator
    {
        yield 'quote in code' => ['12"34', 'https://example.com'];
        yield 'space in code' => ['146 084', 'https://example.com'];
        yield 'empty code' => ['', 'https://example.com'];
    }

    #[DataProvider('unusableCodes')]
    public function test_no_header_is_sent_for_a_code_that_cannot_be_a_structured_string(string $code, string $appUrl): void
    {
        $this->assertNull(OtpTokenHeader::headerValue($code, $appUrl));
    }

    public function test_no_header_is_sent_when_the_app_origin_is_refused(): void
    {
        $this->assertNull(OtpTokenHeader::headerValue('146084', 'http://example.com'));
    }
}
