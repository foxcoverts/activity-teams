<?php

namespace App\Tours\Contracts;

use App\Tours\TourStep;

interface Tour
{
    public function key(): string;

    public function rank(): int;

    public function label(): string;

    /**
     * Livewire / Filament page classes this tour matches.
     *
     * @return list<class-string>
     */
    public function pages(): array;

    public function autoStart(): bool;

    /**
     * Driver.js overlay click: none (ignore), close (skip tour), or nextStep.
     *
     * @return 'none'|'close'|'nextStep'
     */
    public function overlayClickBehavior(): string;

    /**
     * @return list<TourStep>
     */
    public function steps(): array;
}
