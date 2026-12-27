<?php

declare(strict_types=1);

namespace App\Filament\Support\Forms;

use Filament\Forms\Components\Select;
use Illuminate\Support\Str;

abstract class AvatarSelect extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->native(false)
            ->allowHtml()
            ->searchable();
    }

    /** Filament's local search matches the entire HTML label, including image markup. */
    public function hasDynamicSearchResults(): bool
    {
        return parent::hasDynamicSearchResults() || ($this->isSearchable() && $this->shouldSearchLabels());
    }

    /**
     * @return array<array-key, string|array<array-key, string>>
     */
    public function getSearchResults(string $search): array
    {
        if (parent::hasDynamicSearchResults()) {
            return parent::getSearchResults($search);
        }

        return $this->matchingOptions($this->getOptions(), $search);
    }

    /**
     * @param  array<array-key, mixed>  $options
     * @return array<array-key, string|array<array-key, string>>
     */
    private function matchingOptions(array $options, string $search): array
    {
        $results = [];

        foreach ($options as $value => $label) {
            if (is_array($label)) {
                $group = [];

                foreach ($label as $groupValue => $groupLabel) {
                    if (is_string($groupLabel) && $this->optionMatches($groupValue, $groupLabel, $search)) {
                        $group[$groupValue] = $groupLabel;
                    }
                }

                if ($group !== []) {
                    $results[$value] = $group;
                }

                continue;
            }

            if (is_string($label) && $this->optionMatches($value, $label, $search)) {
                $results[$value] = $label;
            }
        }

        return $results;
    }

    private function optionMatches(int|string $value, string $label, string $search): bool
    {
        $plain = html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5);

        if ($this->shouldSearchLabels() && Str::contains($plain, $search, ignoreCase: true)) {
            return true;
        }

        return $this->shouldSearchValues() && Str::contains((string) $value, $search, ignoreCase: true);
    }
}
