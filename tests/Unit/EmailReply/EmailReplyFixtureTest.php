<?php

declare(strict_types=1);

namespace Tests\Unit\EmailReply;

use App\Support\EmailReply\EmailReplyParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class EmailReplyFixtureTest extends TestCase
{
    #[DataProvider('fixtureProvider')]
    public function test_fixture_parses_to_expected_body(string $directory): void
    {
        $meta = json_decode((string) file_get_contents($directory.'/meta.json'), true, flags: JSON_THROW_ON_ERROR);
        $expected = $this->readOptional($directory.'/expected.txt') ?? '';
        $parser = new EmailReplyParser;

        if (($meta['source'] ?? 'plain') === 'imip') {
            $ics = (string) file_get_contents($directory.'/input.ics');
            $fallback = $this->readOptional($directory.'/email-body.txt');
            $result = $parser->parseImipComment($ics, $fallback);
        } else {
            $result = $parser->parsePlainReply((string) file_get_contents($directory.'/input.txt'));
        }

        $this->assertSame(
            $this->normalise($expected),
            $this->normalise($result->body),
            'Unexpected cleaned body for '.$meta['id'],
        );

        $expectedFlags = $meta['expected_flags'] ?? [];
        sort($expectedFlags);
        $actualFlags = $result->flags;
        sort($actualFlags);

        $this->assertSame($expectedFlags, $actualFlags, 'Unexpected flags for '.$meta['id']);

        if (isset($meta['expected_source_used'])) {
            $this->assertSame($meta['expected_source_used'], $result->sourceUsed);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function fixtureProvider(): array
    {
        $root = dirname(__DIR__, 2).'/Fixtures/InboundReplies';
        $cases = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getFilename() !== 'meta.json') {
                continue;
            }

            $directory = $file->getPath();
            $id = basename($directory);
            $cases[$id] = [$directory];
        }

        ksort($cases);

        return $cases;
    }

    private function readOptional(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        return (string) file_get_contents($path);
    }

    private function normalise(string $value): string
    {
        return str_replace("\r\n", "\n", rtrim($value));
    }
}
