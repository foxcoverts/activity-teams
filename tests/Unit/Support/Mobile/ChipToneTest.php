<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Mobile;

use App\Support\Mobile\ChipTone;
use App\Support\Palette;
use Illuminate\Support\Arr;
use PHPUnit\Framework\TestCase;

final class ChipToneTest extends TestCase
{
    public function test_style_declarations_survive_laravel_css_style_encoding(): void
    {
        $style = ChipTone::style(Palette::positive());

        $this->assertNotNull($style);
        $this->assertStringContainsString('--mobile-chip-bg:', $style);
        $this->assertStringContainsString('--mobile-chip-fg:', $style);
        $this->assertStringContainsString('--mobile-chip-fg-dark:', $style);
        $this->assertStringContainsString('--mobile-chip-accent:', $style);

        $encoded = Arr::toCssStyles([$style]);

        $this->assertStringContainsString('--mobile-chip-bg: #', $encoded);
        $this->assertDoesNotMatchRegularExpression('/--mobile-chip-bg;\s/', $encoded);
    }

    public function test_empty_colour_yields_no_style(): void
    {
        $this->assertNull(ChipTone::style(null));
        $this->assertNull(ChipTone::style([]));
    }
}
