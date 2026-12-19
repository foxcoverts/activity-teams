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
        public readonly bool $navbarShortcut = false,
        public readonly bool $advanceOnChoice = false,
        public readonly bool $onlyWhenDisabled = false,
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

    /**
     * Header / navbar chrome that appears after an action (e.g. cart shortcut after
     * add-to-basket). Waits until the target is visible, dismisses Filament toasts
     * that often cover it, then soft-stops on click (handoff survives navigation).
     */
    public static function navbarShortcut(?string $element, string $title, string $description, string $side = 'bottom'): self
    {
        return new self(
            $element,
            $title,
            $description,
            $side,
            allowPageInteraction: true,
            advanceOn: 'click',
            ensure: TourEnsure::NavbarShortcutReady,
            navbarShortcut: true,
        );
    }

    public function allowPageInteraction(bool $allow = true): self
    {
        return $this->with(allowPageInteraction: $allow);
    }

    /**
     * @param  'click'  $event
     */
    public function advanceOn(string $event = 'click'): self
    {
        return $this->with(advanceOn: $event);
    }

    /**
     * Select inside the target: the tour steps aside while its dropdown is open,
     * advances when a different option is chosen, and returns if it closes unchanged.
     * The page may refuse a choice by dispatching `tour-choice` with `accepted: false`.
     */
    public function advanceOnChoice(): self
    {
        return $this->with(allowPageInteraction: true, advanceOnChoice: true);
    }

    /**
     * Branch for a control that is present but disabled (e.g. Send before any line
     * is ticked): run only then, and skip when it is missing or enabled. Pair with
     * an enabled-path step on the same target, which skipIfMissing() skips while disabled.
     */
    public function onlyWhenDisabled(): self
    {
        return $this->with(skipIfMissing: true, onlyWhenDisabled: true);
    }

    public function ensure(string $name): self
    {
        return $this->with(ensure: $name);
    }

    /**
     * Page class this step belongs on. When set and different from the current
     * page, advancing into this step is a multi-page handoff.
     *
     * @param  class-string  $pageClass
     */
    public function page(string $pageClass): self
    {
        return $this->with(page: $pageClass);
    }

    /**
     * Skip this step when its element is not in the document (e.g. empty panels).
     */
    public function skipIfMissing(bool $skip = true): self
    {
        return $this->with(skipIfMissing: $skip);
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
     *     navbarShortcut: bool,
     *     advanceOnChoice: bool,
     *     onlyWhenDisabled: bool,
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
            'navbarShortcut' => $this->navbarShortcut,
            'advanceOnChoice' => $this->advanceOnChoice,
            'onlyWhenDisabled' => $this->onlyWhenDisabled,
        ];
    }

    private function with(mixed ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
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
