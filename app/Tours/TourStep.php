<?php

namespace App\Tours;

final class TourStep
{
    /**
     * @param  'click'|null  $advanceOn
     */
    public function __construct(
        public readonly ?string $element,
        public readonly string $title,
        public readonly string $description,
        public readonly string $side = 'bottom',
        public readonly bool $allowPageInteraction = false,
        public readonly ?string $advanceOn = null,
        public readonly ?string $ensure = null,
    ) {}

    public static function make(?string $element, string $title, string $description, string $side = 'bottom'): self
    {
        return new self($element, $title, $description, $side);
    }

    public function allowPageInteraction(bool $allow = true): self
    {
        return new self(
            $this->element,
            $this->title,
            $this->description,
            $this->side,
            $allow,
            $this->advanceOn,
            $this->ensure,
        );
    }

    /**
     * @param  'click'  $event
     */
    public function advanceOn(string $event = 'click'): self
    {
        return new self(
            $this->element,
            $this->title,
            $this->description,
            $this->side,
            $this->allowPageInteraction,
            $event,
            $this->ensure,
        );
    }

    public function ensure(string $name): self
    {
        return new self(
            $this->element,
            $this->title,
            $this->description,
            $this->side,
            $this->allowPageInteraction,
            $this->advanceOn,
            $name,
        );
    }

    /**
     * @return array{
     *     element: ?string,
     *     title: string,
     *     description: string,
     *     side: string,
     *     allowPageInteraction: bool,
     *     advanceOn: ?string,
     *     ensure: ?string,
     * }
     */
    public function toArray(): array
    {
        return [
            'element' => $this->resolveElementSelector(),
            'title' => $this->title,
            'description' => $this->description,
            'side' => $this->side,
            'allowPageInteraction' => $this->allowPageInteraction,
            'advanceOn' => $this->advanceOn,
            'ensure' => $this->ensure,
        ];
    }

    private function resolveElementSelector(): ?string
    {
        if ($this->element === null || $this->element === '') {
            return null;
        }

        if (
            str_starts_with($this->element, '.')
            || str_starts_with($this->element, '#')
            || str_starts_with($this->element, '[')
        ) {
            return $this->element;
        }

        return '[data-tour="'.$this->element.'"]';
    }
}
