<?php

declare(strict_types=1);

namespace App\Filament\Support\Forms;

use App\Enums\BrandColor;
use App\Support\Avatars;
use Filament\Forms\Components\Select;
use Illuminate\Support\Str;

class BrandColorSelect extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->native(false)
            ->allowHtml()
            ->searchable()
            ->options(fn (): array => collect(BrandColor::cases())
                ->mapWithKeys(fn (BrandColor $color): array => [
                    $color->value => $color->getLabel(),
                ])
                ->all());
    }

    public function getOptions(): array
    {
        return $this->renderOptions(parent::getOptions());
    }

    /** Filament's local search matches the entire HTML label, including image markup. */
    public function hasDynamicSearchResults(): bool
    {
        return parent::hasDynamicSearchResults() || ($this->isSearchable() && $this->shouldSearchLabels());
    }

    /**
     * @return array<array-key, string>
     */
    public function getSearchResults(string $search): array
    {
        if (parent::hasDynamicSearchResults()) {
            return parent::getSearchResults($search);
        }

        return $this->renderOptions(parent::getOptions(), $search);
    }

    public static function optionLabel(BrandColor $color): string
    {
        // `flex` (not inline-flex): Filament wraps HTML labels in a block
        // span; inline-flex baseline alignment leaves a few pixels below the swatch.
        return '<span class="flex items-center gap-2">'
            .'<img src="'.e(Avatars::brandSwatchUrl($color, 24)).'" alt="" width="20" height="20" class="size-5 rounded" />'
            .e($color->getLabel())
            .'</span>';
    }

    /**
     * @param  array<array-key, mixed>  $labels
     * @return array<array-key, string>
     */
    private function renderOptions(array $labels, ?string $search = null): array
    {
        $options = [];

        foreach ($labels as $value => $label) {
            $html = $this->renderOption($value, is_string($label) ? $label : (string) $label, $search);

            if ($html !== null) {
                $options[$value] = $html;
            }
        }

        return $options;
    }

    /** Null when the option does not match the search. */
    private function renderOption(int|string $value, string $label, ?string $search): ?string
    {
        $color = BrandColor::tryFrom((string) $value);

        if ($search !== null && ! $this->matchesSearch($search, $value, $label)) {
            return null;
        }

        return $color instanceof BrandColor
            ? self::optionLabel($color)
            : e($label);
    }

    private function matchesSearch(string $search, int|string $value, string $label): bool
    {
        return ($this->shouldSearchLabels() && Str::contains($label, $search, ignoreCase: true))
            || ($this->shouldSearchValues() && Str::contains((string) $value, $search, ignoreCase: true));
    }
}
