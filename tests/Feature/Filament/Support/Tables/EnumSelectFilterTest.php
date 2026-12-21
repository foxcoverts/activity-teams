<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Tables;

use App\Filament\Support\Tables\EnumSelectFilter;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\Indicator;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EnumSelectFilterTest extends TestCase
{
    public function test_search_and_options_respect_the_subset_and_keep_numeric_keys(): void
    {
        $filter = EnumSelectFilter::make('status')
            ->options(FilterStatus::class)
            ->onlyCases([FilterStatus::Ready, FilterStatus::Unknown])
            ->searchable();

        $field = $filter->getFormField();

        $this->assertFalse($field->hasDynamicOptions());
        $this->assertSame(['0', '9'], array_column($field->getOptionsForJs(), 'value'));
        $this->assertSame([], $field->getSearchResultsForJs('svg'));
        $this->assertSame([], $field->getSearchResultsForJs('late'));
        $this->assertStringContainsString('<svg', $field->getSearchResultsForJs('ready')[0]['label']);
        $this->assertSame('Unknown', $field->getOptions()[9]);
    }

    public function test_zero_gets_a_colored_indicator_with_escaped_filter_and_option_labels(): void
    {
        $filter = $this->filter(['value' => '0'])->label('State & <type>');

        [$indicator] = $filter->getIndicators();

        $this->assertSame('success', $indicator->getColor());
        $label = $this->renderedText($indicator->getLabel());
        $this->assertStringContainsString('aria-hidden="true"', $label);
        $this->assertStringContainsString('State &amp; &lt;type&gt;:', $label);
        $this->assertStringContainsString('&lt;Ready&gt;', $label);
    }

    public function test_multiple_values_share_one_neutral_indicator_with_individually_colored_icons(): void
    {
        $filter = $this->filter(['values' => ['0', '4', '99']])->multiple();

        $indicators = $filter->getIndicators();

        $this->assertCount(1, $indicators);
        $this->assertNull($indicators[0]->getColor());
        $label = $this->renderedText($indicators[0]->getLabel());
        $this->assertStringContainsString('var(--success-500)', $label);
        $this->assertStringContainsString('var(--warning-500)', $label);
        $this->assertSame('Status: <Ready> & Late', Str::squish(html_entity_decode(strip_tags($label))));
    }

    public function test_empty_unknown_and_excluded_values_have_no_indicator(): void
    {
        $this->assertSame([], $this->filter([])->getIndicators());
        $this->assertSame([], $this->filter(['value' => '99'])->getIndicators());
        $this->assertSame([], $this->filter(['values' => ['4']])->multiple()->onlyCases([FilterStatus::Ready])->getIndicators());
    }

    public function test_grouped_filter_limits_choices_and_uses_the_selected_cases_color(): void
    {
        $filter = $this->filter(['value' => '0'])
            ->groupedOptions(['none' => 'None', 'States' => FilterStatus::class, 'Other' => OtherStatus::class])
            ->onlyCases([FilterStatus::Ready]);

        $options = $filter->getFormField()->getOptions();
        $this->assertSame(['States'], array_keys($options));
        $this->assertSame([0], array_keys($this->optionGroup($options, 'States')));
        $this->assertStringContainsString('<svg', $options['States'][0]);
        [$indicator] = $filter->getIndicators();
        $this->assertSame('success', $indicator->getColor());
        $this->assertStringContainsString('&lt;Ready&gt;', $this->renderedText($indicator->getLabel()));
    }

    public function test_a_custom_indicator_can_replace_the_default(): void
    {
        $indicator = Indicator::make('Custom')->removable(false);
        $filter = $this->filter(['value' => '4'])->indicator($indicator);

        $this->assertSame([$indicator], $filter->getIndicators());
    }

    /** @param array<string, mixed> $state */
    private function filter(array $state): EnumSelectFilter
    {
        $filter = new class('status') extends EnumSelectFilter
        {
            /** @var array<string, mixed> */
            public array $state;

            /**
             * @return array<string, mixed>
             */
            public function getState(): array
            {
                return $this->state;
            }
        };
        $filter->configure();
        $filter->state = $state;

        return $filter->options(FilterStatus::class);
    }
}

enum FilterStatus: int implements HasColor, HasIcon, HasLabel
{
    case Ready = 0;
    case Late = 4;
    case Unknown = 9;

    public function getLabel(): string
    {
        return match ($this) {
            self::Ready => '<Ready>',
            default => $this->name,
        };
    }

    public function getColor(): ?string
    {
        return match ($this) {
            self::Ready => 'success',
            self::Late => 'warning',
            self::Unknown => null,
        };
    }

    public function getIcon(): ?Heroicon
    {
        return match ($this) {
            self::Ready => Heroicon::CheckCircle,
            self::Late => Heroicon::Clock,
            self::Unknown => null,
        };
    }
}

enum OtherStatus: string
{
    case Draft = 'draft';
}
