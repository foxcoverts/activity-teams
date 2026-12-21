<?php

namespace App\Filament\Support\Forms;

use Filament\Forms\Components\Concerns\HasColors;
use Filament\Forms\Components\Concerns\HasIcons;
use Filament\Forms\Components\Select;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Enums\IconSize;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;

use function Filament\Support\generate_icon_html;

class EnumSelect extends Select
{
    use HasColors;
    use HasIcons;

    protected function setUp(): void
    {
        parent::setUp();

        $this->native(false)
            ->allowHtml(static fn (self $component): bool => is_a($component->getEnum() ?? '', HasIcon::class, allow_string: true));
    }

    /**
     * Mixed enum groups submit scalar option values, not cases of a single enum.
     *
     * @param  array<array-key, string|Htmlable>|GroupedEnumOptions  $groups
     */
    public function groupedOptions(array|GroupedEnumOptions $groups): static
    {
        $options = is_array($groups) ? new GroupedEnumOptions($groups) : $groups;

        return $this->enum(null)
            ->options($options)
            ->icons($options->icons)
            ->colors($options->colors)
            ->allowHtml($options->icons !== []);
    }

    public function getOptions(): array
    {
        $options = parent::getOptions();

        return $this->isHtmlAllowed() ? $this->renderOptions($options) : $options;
    }

    /** Filament's local search matches the entire HTML label, including SVG markup. */
    public function hasDynamicSearchResults(): bool
    {
        return parent::hasDynamicSearchResults() || ($this->isHtmlAllowed() && $this->isSearchable() && $this->shouldSearchLabels());
    }

    /**
     * @return array<array-key, string|array<array-key, string>>
     */
    public function getSearchResults(string $search): array
    {
        if (parent::hasDynamicSearchResults() || ! $this->isHtmlAllowed()) {
            return parent::getSearchResults($search);
        }

        return $this->renderOptions(parent::getOptions(), $search);
    }

    public function getOptionIconHtml(int|string $value, IconSize $size = IconSize::Medium): ?Htmlable
    {
        $icon = $this->getIcon($value);

        if (blank($icon)) {
            return null;
        }

        $color = $this->getColorVariable($value);

        return generate_icon_html($icon, attributes: new ComponentAttributeBag([
            'aria-hidden' => 'true',
            'style' => 'flex-shrink:0;'.($color !== null ? "{$color};color:var(--color-500)" : ''),
        ]), size: $size);
    }

    /**
     * The 500 shade of the option's colour, the only one an option icon uses. Filament's
     * get_color_css_variables() wants a full shade palette; the colours here are looser.
     */
    private function getColorVariable(int|string $value): ?string
    {
        $color = $this->getColor($value);

        if (is_string($color)) {
            return "--color-500:var(--{$color}-500)";
        }

        $shade = $color[500] ?? null;

        return $shade === null ? null : "--color-500:{$shade}";
    }

    /**
     * @param  array<array-key, string|Htmlable|array<array-key, string|Htmlable>>  $labels
     * @return array<array-key, string|array<array-key, string>>
     */
    private function renderOptions(array $labels, ?string $search = null): array
    {
        $options = [];

        foreach ($labels as $value => $label) {
            if (is_array($label)) {
                $group = $this->renderGroup($label, $search);

                if ($group !== []) {
                    $options[$value] = $group;
                }

                continue;
            }

            $html = $this->renderOption($value, $label, $search);

            if ($html !== null) {
                $options[$value] = $html;
            }
        }

        return $options;
    }

    /**
     * @param  array<array-key, string|Htmlable>  $labels
     * @return array<array-key, string>
     */
    private function renderGroup(array $labels, ?string $search): array
    {
        $options = [];

        foreach ($labels as $value => $label) {
            $html = $this->renderOption($value, $label, $search);

            if ($html !== null) {
                $options[$value] = $html;
            }
        }

        return $options;
    }

    /** Null when the option does not match the search. */
    private function renderOption(int|string $value, string|Htmlable $label, ?string $search): ?string
    {
        if ($search !== null && ! $this->matchesSearch($search, $value, $label)) {
            return null;
        }

        $glyph = $this->getOptionIconHtml($value);

        return $glyph instanceof Htmlable
            ? '<span style="display:flex;align-items:center;gap:0.5rem">'
                .$glyph->toHtml().'<span>'.e($label).'</span></span>'
            : e($label);
    }

    private function matchesSearch(string $search, int|string $value, string|Htmlable $label): bool
    {
        $text = $label instanceof Htmlable ? html_entity_decode(strip_tags($label->toHtml())) : $label;

        return ($this->shouldSearchLabels() && Str::contains($text, $search, ignoreCase: true))
            || ($this->shouldSearchValues() && Str::contains((string) $value, $search, ignoreCase: true));
    }
}
