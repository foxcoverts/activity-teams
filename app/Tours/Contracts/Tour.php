<?php

namespace App\Tours\Contracts;

use App\Models\User;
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
     * Whether this tour is in the user’s audience at all (role / capability).
     * False hides it from Help entirely — use for tours that can never apply
     * (e.g. manager setup when the user manages no teams).
     */
    public function isOffered(User $user): bool;

    /**
     * Whether the live UI this tour needs is present for the user on this page.
     * Unavailable tours stay out of unplayed / auto-start / the Help badge.
     */
    public function isAvailable(User $user, ?string $pageClass): bool;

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
