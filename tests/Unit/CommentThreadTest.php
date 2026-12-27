<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\CommentThread;
use PHPUnit\Framework\TestCase;

final class CommentThreadTest extends TestCase
{
    public function test_a_comment_query_hides_older_rows_until_they_are_asked_for(): void
    {
        $items = [
            ['id' => 'older'],
            ['id' => 'target'],
            ['id' => 'newer'],
        ];

        $hidden = CommentThread::windowRows($items, 'target', false);

        $this->assertSame(['target', 'newer'], array_column($hidden['visible'], 'id'));
        $this->assertSame(['older'], array_column($hidden['older'], 'id'));
        $this->assertTrue($hidden['has_older']);
        $this->assertSame('target', $hidden['highlight_id']);

        $shown = CommentThread::windowRows($items, 'target', true);

        $this->assertSame(['older', 'target', 'newer'], array_column($shown['visible'], 'id'));
    }

    public function test_a_missing_comment_query_leaves_the_full_thread(): void
    {
        $items = [
            ['id' => 'one'],
            ['id' => 'two'],
        ];

        $window = CommentThread::windowRows($items, 'missing', false);

        $this->assertSame($items, $window['visible']);
        $this->assertSame([], $window['older']);
        $this->assertFalse($window['has_older']);
        $this->assertNull($window['highlight_id']);
    }
}
