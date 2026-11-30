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
     * @return list<TourStep>
     */
    public function steps(): array;
}
