<?php

namespace App\Support\Mobile;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use JsonSerializable;

/**
 * One choice for `<x-mobile.select>`: plain label for the native select, rich data for a later enhancer.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class SelectOption implements Arrayable, JsonSerializable
{
    /**
     * @param  array<int, string>|null  $color  Palette / HasColor shade array, shown as a soft tone.
     */
    public function __construct(
        public string $value,
        public string $label,
        public ?string $group = null,
        public ?string $description = null,
        public ?string $avatarUrl = null,
        public string|Heroicon|null $icon = null,
        public ?array $color = null,
        public bool $disabled = false,
    ) {}

    public static function fromEnum(HasLabel&HasIcon&HasColor&\BackedEnum $case, ?string $group = null): self
    {
        $icon = $case->getIcon();
        $color = $case->getColor();
        $label = $case->getLabel();

        return new self(
            value: (string) $case->value,
            label: match (true) {
                $label instanceof Htmlable => strip_tags($label->toHtml()),
                $label === null => (string) $case->value,
                default => $label,
            },
            group: $group,
            icon: match (true) {
                $icon instanceof Heroicon => 'heroicon-'.$icon->value,
                is_string($icon) => $icon,
                default => null,
            },
            color: is_array($color) ? $color : null,
        );
    }

    /**
     * The text a native `<option>` shows: label, plus the description when one helps tell options apart.
     */
    public function nativeLabel(): string
    {
        return filled($this->description) ? $this->label.' · '.$this->description : $this->label;
    }

    /**
     * @return array{value: string, label: string, group: ?string, description: ?string, avatar_url: ?string, icon: ?string, tone: array{bg: string, fg: string, fg_dark: string, accent: string}|null, disabled: bool}
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label,
            'group' => $this->group,
            'description' => $this->description,
            'avatar_url' => $this->avatarUrl,
            'icon' => $this->icon instanceof Heroicon
                ? 'heroicon-'.$this->icon->value
                : $this->icon,
            'tone' => $this->color === null ? null : ChipTone::vars($this->color),
            'disabled' => $this->disabled,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
