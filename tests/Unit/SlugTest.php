<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function titles(): \Iterator
    {
        yield 'ampersand emails' => ['Emails & Digests', 'emails-and-digests'];
        yield 'ampersand permits' => ['Permits & Keys', 'permits-and-keys'];
        yield 'ampersand documents' => ['Documents & Incident Reporting', 'documents-and-incident-reporting'];
        yield 'at sign' => ['Support @ Home', 'support-at-home'];
    }

    #[DataProvider('titles')]
    public function test_make_expands_dictionary_characters(string $value, string $expected): void
    {
        $this->assertSame($expected, Slug::make($value));
    }
}
