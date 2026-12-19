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
use function Filament\Support\get_color_css_variables;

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

    public function getOptions(): array
    {
        return $this->isHtmlAllowed() ? $this->renderOptions() : parent::getOptions();
    }

    /** Filament's local search matches the entire HTML label, including SVG markup. */
    public function hasDynamicSearchResults(): bool
    {
        return parent::hasDynamicSearchResults() || ($this->isHtmlAllowed() && $this->isSearchable() && $this->shouldSearchLabels());
    }

    public function getSearchResults(string $search): array
    {
        if (parent::hasDynamicSearchResults() || ! $this->isHtmlAllowed()) {
            return parent::getSearchResults($search);
        }

        return $this->renderOptions($search);
    }

    public function getOptionIconHtml(int|string $value, IconSize $size = IconSize::Medium): ?Htmlable
    {
        $icon = $this->getIcon($value);

        if (blank($icon)) {
            return null;
        }

        $color = get_color_css_variables($this->getColor($value), [500]);

        return generate_icon_html($icon, attributes: new ComponentAttributeBag([
            'aria-hidden' => 'true',
            'style' => 'flex-shrink:0;'.($color ? "{$color};color:var(--color-500)" : ''),
        ]), size: $size);
    }

    /** @return array<array-key, string> */
    private function renderOptions(?string $search = null): array
    {
        $options = [];

        foreach (parent::getOptions() as $value => $label) {
            if ($search !== null && ! $this->matchesSearch($search, $value, $label)) {
                continue;
            }

            $glyph = $this->getOptionIconHtml($value);
            $options[$value] = $glyph === null
                ? e($label)
                : '<span style="display:flex;align-items:center;gap:0.5rem">'
                    .$glyph->toHtml().'<span>'.e($label).'</span></span>';
        }

        return $options;
    }

    private function matchesSearch(string $search, int|string $value, string|Htmlable $label): bool
    {
        $text = $label instanceof Htmlable ? html_entity_decode(strip_tags($label->toHtml())) : $label;

        return ($this->shouldSearchLabels() && Str::contains($text, $search, ignoreCase: true))
            || ($this->shouldSearchValues() && Str::contains((string) $value, $search, ignoreCase: true));
    }
}
