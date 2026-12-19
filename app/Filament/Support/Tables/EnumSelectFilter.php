<?php

namespace App\Filament\Support\Tables;

use App\Filament\Support\Forms\EnumSelect;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\IconSize;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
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

    /** @param array<BackedEnum> $cases */
    public function onlyCases(array $cases): static
    {
        $this->allowedValues = array_column($cases, 'value');

        return $this;
    }

    public function getOptions(): array
    {
        $options = parent::getOptions();

        return $this->allowedValues === null ? $options : Arr::only($options, $this->allowedValues);
    }

    public function getFormField(): Select
    {
        $field = $this->enumField();

        if ($field === null || $this->isNative()) {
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
        if (! is_string($this->options) || ! enum_exists($this->options) || $this->hasRelationship()) {
            return null;
        }

        return EnumSelect::make($this->isMultiple() ? 'values' : 'value')->enum($this->options);
    }

    /** @param array<string, mixed> $state */
    private function enumIndicator(array $state): ?Indicator
    {
        $field = $this->enumField();

        if ($field === null) {
            return null;
        }

        $values = $this->isMultiple() ? ($state['values'] ?? []) : Arr::wrap($state['value'] ?? null);
        $selected = Arr::only($this->getOptions(), $values);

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

        return Indicator::make(new HtmlString('<span style="white-space:normal">'.$content.'</span>'))
            ->color(count($selected) === 1 ? $field->getColor(array_key_first($selected)) : null);
    }
}
