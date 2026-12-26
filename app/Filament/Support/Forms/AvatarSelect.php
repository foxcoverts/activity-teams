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
     * @return array<string>
     */
    public function getSearchResults(string $search): array
    {
        if (parent::hasDynamicSearchResults()) {
            return parent::getSearchResults($search);
        }

        $results = [];

        foreach ($this->getOptions() as $value => $label) {
            if (! is_string($label)) {
                continue;
            }

            $plain = html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5);

            if ($this->shouldSearchLabels() && Str::contains($plain, $search, ignoreCase: true)) {
                $results[$value] = $label;

                continue;
            }

            if ($this->shouldSearchValues() && Str::contains((string) $value, $search, ignoreCase: true)) {
                $results[$value] = $label;
            }
        }

        return $results;
    }
}
