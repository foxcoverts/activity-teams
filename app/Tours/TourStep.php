<?php

namespace App\Tours;

final class TourStep
{
    /**
     * @param  'click'|null  $advanceOn
     * @param  class-string|null  $page
     */
    public function __construct(
        public readonly ?string $element,
        public readonly string $title,
        public readonly string $description,
        public readonly string $side = 'bottom',
        public readonly bool $allowPageInteraction = false,
        public readonly ?string $advanceOn = null,
        public readonly ?string $ensure = null,
        public readonly ?string $page = null,
        public readonly bool $skipIfMissing = false,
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
            $this->page,
            $this->skipIfMissing,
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
            $this->page,
            $this->skipIfMissing,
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
            $this->page,
            $this->skipIfMissing,
        );
    }

    /**
     * Page class this step belongs on. When set and different from the current
     * page, advancing into this step is a multi-page handoff.
     *
     * @param  class-string  $pageClass
     */
    public function page(string $pageClass): self
    {
        return new self(
            $this->element,
            $this->title,
            $this->description,
            $this->side,
            $this->allowPageInteraction,
            $this->advanceOn,
            $this->ensure,
            $pageClass,
            $this->skipIfMissing,
        );
    }

    /**
     * Skip this step when its element is not in the document (e.g. empty panels).
     */
    public function skipIfMissing(bool $skip = true): self
    {
        return new self(
            $this->element,
            $this->title,
            $this->description,
            $this->side,
            $this->allowPageInteraction,
            $this->advanceOn,
            $this->ensure,
            $this->page,
            $skip,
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
     *     page: ?string,
     *     skipIfMissing: bool,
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
            'page' => $this->page,
            'skipIfMissing' => $this->skipIfMissing,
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
