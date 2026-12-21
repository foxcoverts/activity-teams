<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SlugTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function titles(): array
    {
        return [
            'ampersand emails' => ['Emails & Digests', 'emails-and-digests'],
            'ampersand permits' => ['Permits & Keys', 'permits-and-keys'],
            'ampersand documents' => ['Documents & Incident Reporting', 'documents-and-incident-reporting'],
            'at sign' => ['Support @ Home', 'support-at-home'],
        ];
    }

    #[DataProvider('titles')]
    public function test_make_expands_dictionary_characters(string $value, string $expected): void
    {
        $this->assertSame($expected, Slug::make($value));
    }
}
