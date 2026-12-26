<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Forms;

use App\Enums\BrandColor;
use App\Filament\Support\Forms\BrandColorSelect;
use App\Support\Avatars;
use Tests\TestCase;

final class BrandColorSelectTest extends TestCase
{
    public function test_options_render_a_rounded_swatch_and_the_colour_name(): void
    {
        $field = BrandColorSelect::make('color');

        $options = $field->getOptionsForJs();
        $blue = collect($options)->firstWhere('value', BrandColor::Blue->value);

        $this->assertIsArray($blue);
        $this->assertStringContainsString(e(Avatars::brandSwatchUrl(BrandColor::Blue, 24)), $blue['label']);
        $this->assertStringContainsString('class="size-5 rounded"', $blue['label']);
        $this->assertStringContainsString(BrandColor::Blue->getLabel(), $blue['label']);
        $this->assertTrue($field->isHtmlAllowed());
        $this->assertFalse($field->isNative());
    }

    public function test_search_matches_colour_names_but_not_swatch_markup(): void
    {
        $field = BrandColorSelect::make('color');

        $this->assertTrue($field->hasDynamicSearchResults());
        $this->assertSame([], $field->getSearchResultsForJs('img'));
        $this->assertSame([], $field->getSearchResultsForJs('ui-avatars'));
        $this->assertSame([], $field->getSearchResultsForJs(BrandColor::Teal->hex()));

        $matches = $field->getSearchResultsForJs('TEAL');

        $this->assertCount(1, $matches);
        $this->assertSame(BrandColor::Teal->value, $matches[0]['value']);
        $this->assertStringContainsString(BrandColor::Teal->getLabel(), $matches[0]['label']);
    }
}
