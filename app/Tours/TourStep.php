<?php

namespace App\Tours;

final class TourStep
{
    public function __construct(
        public readonly ?string $element,
        public readonly string $title,
        public readonly string $description,
        public readonly string $side = 'bottom',
    ) {}

    public static function make(?string $element, string $title, string $description, string $side = 'bottom'): self
    {
        return new self($element, $title, $description, $side);
    }

    /**
     * @return array{element: ?string, title: string, description: string, side: string}
     */
    public function toArray(): array
    {
        return [
            'element' => $this->element !== null ? '[data-tour="'.$this->element.'"]' : null,
            'title' => $this->title,
            'description' => $this->description,
            'side' => $this->side,
        ];
    }
}
