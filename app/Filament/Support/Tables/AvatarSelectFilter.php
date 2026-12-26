<?php

declare(strict_types=1);

namespace App\Filament\Support\Tables;

use App\Filament\Support\Forms\AvatarSelect;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;

abstract class AvatarSelectFilter extends SelectFilter
{
    /**
     * @return class-string<AvatarSelect>
     */
    abstract protected function avatarSelectClass(): string;

    abstract protected function avatarIndicatorLabel(mixed $value): ?string;

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->native(false)
            ->searchable()
            ->preload()
            ->indicateUsing(fn (self $filter, array $state): array => $filter->avatarIndicators($state));
    }

    public function getFormField(): Select
    {
        $selectClass = $this->avatarSelectClass();

        $field = $selectClass::make($this->isMultiple() ? 'values' : 'value')
            ->label($this->getLabel())
            ->multiple($this->isMultiple())
            ->placeholder($this->getPlaceholder())
            ->searchable($this->getSearchable())
            ->selectablePlaceholder($this->canSelectPlaceholder())
            ->preload($this->isPreloaded())
            ->native($this->isNative())
            ->optionsLimit($this->getOptionsLimit());

        if ($this->hasRelationship()) {
            $field
                ->relationship(
                    $this->getRelationshipName(),
                    $this->getRelationshipTitleAttribute(),
                    $this->modifyRelationshipQueryUsing,
                )
                ->getSearchResultsUsing(fn (Select $component, ?string $search): array => $this->getSearchResultsFromRelationship($component, $search))
                ->options(fn (Select $component): ?array => $this->getOptionsFromRelationship($component))
                ->getOptionLabelUsing(fn (Select $component): mixed => $this->getOptionLabelFromRelationship($component))
                ->getOptionLabelsUsing(fn (Select $component, array $values): array => $this->getOptionLabelsFromRelationship($component, $values))
                ->forceSearchCaseInsensitive($this->isSearchForcedCaseInsensitive());
        } else {
            $field->options(fn (): array => $this->getOptions());
        }

        if ($this->getOptionLabelUsing instanceof Closure) {
            $field->getOptionLabelUsing($this->getOptionLabelUsing);
        }

        if ($this->getOptionLabelsUsing instanceof Closure) {
            $field->getOptionLabelsUsing($this->getOptionLabelsUsing);
        }

        if ($this->getOptionLabelFromRecordUsing instanceof Closure) {
            $field->getOptionLabelFromRecordUsing($this->getOptionLabelFromRecordUsing);
        }

        if ($this->getSearchResultsUsing instanceof Closure) {
            $field->getSearchResultsUsing($this->getSearchResultsUsing);
        }

        if (filled($defaultState = $this->getDefaultState())) {
            $field->default($defaultState);
        }

        return $field;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<Indicator>
     */
    private function avatarIndicators(array $state): array
    {
        $values = $this->isMultiple() ? ($state['values'] ?? []) : Arr::wrap($state['value'] ?? null);
        $labels = [];

        foreach (Arr::wrap($values) as $value) {
            $label = $this->indicatorLabelFor($value);

            if (filled($label)) {
                $labels[] = $label;
            }
        }

        if ($labels === []) {
            return [];
        }

        $indicator = $this->getIndicator();
        $joined = implode(', ', $labels);

        if ($indicator instanceof Indicator) {
            return [$indicator];
        }

        $prefix = $indicator instanceof Htmlable ? $indicator->toHtml() : $indicator;

        return [Indicator::make("{$prefix}: {$joined}")];
    }

    private function indicatorLabelFor(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (
            $this->hasEmptyRelationshipOption()
            && $value === static::EMPTY_RELATIONSHIP_OPTION_KEY
        ) {
            return $this->getEmptyRelationshipOptionLabel();
        }

        return $this->avatarIndicatorLabel($value);
    }
}
