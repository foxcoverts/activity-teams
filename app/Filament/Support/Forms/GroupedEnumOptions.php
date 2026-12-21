<?php

namespace App\Filament\Support\Forms;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/**
 * Filament groups labels for display but identifies selections by value alone.
 *
 * @implements Arrayable<array-key, string|Htmlable|array<array-key, string|Htmlable>>
 */
final readonly class GroupedEnumOptions implements Arrayable
{
    /** @var array<array-key, string|Htmlable|array<array-key, string|Htmlable>> */
    private array $options;

    /** @var array<array-key, string|BackedEnum|Htmlable> */
    public array $icons;

    /** @var array<array-key, string|array<int|string, string>> */
    public array $colors;

    /** @param array<array-key, string|Htmlable> $groups Group label => backed enum class, or standalone value => label. */
    public function __construct(array $groups)
    {
        $options = [];
        $icons = [];
        $colors = [];
        $seen = [];
        foreach ($groups as $key => $group) {
            if (! is_string($group) || ! enum_exists($group)) {
                $this->registerValue($seen, $key);
                $options[$key] = $group;

                continue;
            }

            if (! is_a($group, BackedEnum::class, allow_string: true)) {
                throw new InvalidArgumentException("Grouped enum [{$group}] must be backed.");
            }

            $groupOptions = [];

            foreach ($group::cases() as $case) {
                $value = $case->value;
                $this->registerValue($seen, $value);
                $groupOptions[$value] = $case instanceof HasLabel ? ($case->getLabel() ?? $case->name) : $case->name;

                if ($case instanceof HasIcon && ($icon = $case->getIcon()) !== null) {
                    $icons[$value] = $icon;
                }

                if ($case instanceof HasColor && ($color = $case->getColor()) !== null) {
                    $colors[$value] = $color;
                }
            }

            if ($groupOptions !== []) {
                $options[$key] = $groupOptions;
            }
        }

        $this->options = $options;
        $this->icons = $icons;
        $this->colors = $colors;
    }

    /**
     * @return array<array-key, string|Htmlable|array<array-key, string|Htmlable>>
     */
    public function toArray(): array
    {
        return $this->options;
    }

    /** @param array<array-key, true> $seen */
    private function registerValue(array &$seen, int|string $value): void
    {
        if (isset($seen[$value])) {
            throw new InvalidArgumentException("Duplicate grouped option value [{$value}].");
        }

        $seen[$value] = true;
    }
}
