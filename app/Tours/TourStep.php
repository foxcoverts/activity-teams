<?php

namespace App\Tours;

final class TourStep
{
    /**
     * Open Filament action / confirm dialog window. Soft-modal steps target this
     * rather than a data-tour that can detach when Alpine hides the modal.
     */
    public const FilamentModalWindow = '.fi-modal.fi-modal-open .fi-modal-window';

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
        public readonly bool $softModal = false,
    ) {}

    public static function make(?string $element, string $title, string $description, string $side = 'bottom'): self
    {
        return new self($element, $title, $description, $side);
    }

    /**
     * Soft confirmation / explore-only Filament modal: highlight the open window,
     * keep Next available, re-drive after ensure opens it, and advance when the
     * member cancels or closes (confirm also closes — same advance).
     *
     * Pair with a prior trigger step that uses advanceOn('click') on the action.
     * Register a TourEnsure::*ModalOpen handler that opens the dialog without
     * .click() on that trigger when this step is the advanceOn target.
     *
     * Always skipIfMissing: the runner pre-skips when the dialog is not open
     * (e.g. the trigger was skipIfMissing). That avoids a multi-second ensure
     * timeout cascade. Prefer gating the tour with isAvailable() when the
     * walkthrough needs the trigger UI, rather than relying on skip alone.
     */
    public static function softModal(string $ensure, string $title, string $description, string $side = 'bottom'): self
    {
        return new self(
            self::FilamentModalWindow,
            $title,
            $description,
            $side,
            allowPageInteraction: true,
            ensure: $ensure,
            skipIfMissing: true,
            softModal: true,
        );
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
            $this->softModal,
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
            $this->softModal,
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
            $this->softModal,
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
            $this->softModal,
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
            $this->softModal,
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
     *     softModal: bool,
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
            'softModal' => $this->softModal,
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
