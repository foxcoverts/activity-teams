<?php

namespace App\Filament\Support\Tables;

use App\Filament\Support\Forms\EnumSelect;
use App\Filament\Support\Forms\GroupedEnumOptions;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\IconSize;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;

class EnumSelectFilter extends SelectFilter
{
    /** @var list<int|string>|null */
    private ?array $allowedValues = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->native(false)
            ->indicator(static fn (self $filter, array $state): ?Indicator => $filter->enumIndicator($state));
    }

    /** @param array<array-key, string|Htmlable> $groups */
    public function groupedOptions(array $groups): static
    {
        return $this->options(new GroupedEnumOptions($groups));
    }

    /** @param array<BackedEnum> $cases */
    public function onlyCases(array $cases): static
    {
        $this->allowedValues = array_column($cases, 'value');

        return $this;
    }

    public function getOptions(): array
    {
        $options = parent::getOptions();

        if ($this->allowedValues === null) {
            return $options;
        }

        if (! $this->options instanceof GroupedEnumOptions) {
            return Arr::only($options, $this->allowedValues);
        }

        $groups = array_filter($options, is_array(...));

        return array_filter(array_map(fn (array $group): array => Arr::only($group, $this->allowedValues), $groups));
    }

    public function getFormField(): Select
    {
        $field = $this->enumField();

        if (! $field instanceof EnumSelect || $this->isNative()) {
            return parent::getFormField();
        }

        $field->label($this->getLabel())
            ->multiple($this->isMultiple())
            ->placeholder($this->getPlaceholder())
            ->searchable($this->getSearchable())
            ->selectablePlaceholder($this->canSelectPlaceholder())
            ->preload($this->isPreloaded())
            ->optionsLimit($this->getOptionsLimit())
            ->getOptionLabelUsing($this->getOptionLabelUsingCallback())
            ->getOptionLabelsUsing($this->getOptionLabelsUsingCallback())
            ->getSearchResultsUsing($this->getSearchResultsUsingCallback())
            ->options($this->getOptions());

        if (filled($default = $this->getDefaultState())) {
            $field->default($default);
        }

        return $field;
    }

    private function enumField(): ?EnumSelect
    {
        if ($this->hasRelationship()) {
            return null;
        }

        $name = $this->isMultiple() ? 'values' : 'value';

        if ($this->options instanceof GroupedEnumOptions) {
            return EnumSelect::make($name)->groupedOptions($this->options);
        }

        return is_string($this->options) && enum_exists($this->options)
            ? EnumSelect::make($name)->enum($this->options)
            : null;
    }

    /** @param array<string, mixed> $state */
    private function enumIndicator(array $state): ?Indicator
    {
        $field = $this->enumField();

        if (! $field instanceof EnumSelect) {
            return null;
        }

        $values = $this->isMultiple() ? ($state['values'] ?? []) : Arr::wrap($state['value'] ?? null);
        $options = Arr::mapWithKeys(
            $this->getOptions(),
            static fn (string|Htmlable|array $label, int|string $key): array => is_array($label) ? $label : [$key => $label],
        );
        $selected = Arr::only($options, $values);

        if ($selected === []) {
            return null;
        }

        $labels = [];

        foreach ($selected as $value => $label) {
            $icon = $field->getOptionIconHtml($value, IconSize::Small);
            $labels[] = '<span style="display:inline-flex;vertical-align:top;align-items:center;gap:0.25rem;white-space:nowrap">'
                .$icon?->toHtml().e($label).'</span>';
        }

        $content = e($this->getLabel()).': '.Arr::join($labels, ', ', ' &amp; ');

        $color = count($selected) === 1 ? $field->getColor(array_key_first($selected)) : null;

        return Indicator::make(new HtmlString('<span style="white-space:normal">'.$content.'</span>'))
            ->color(is_array($color) ? array_map(strval(...), $color) : $color);
    }
}
