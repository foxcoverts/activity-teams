<?php

declare(strict_types=1);

namespace App\Tours\Contracts;

use App\Models\User;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

interface Tour
{
    public function key(): string;

    public function rank(): int;

    public function label(): string;

    /**
     * Search-only synonyms for global Help search. Never shown in the UI.
     *
     * @return list<string>
     */
    public function keywords(): array;

    /**
     * Livewire / Filament page classes this tour matches.
     * An empty list matches every Filament page (global chrome such as the notification bell).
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
     * Driver.js overlay click: ignore, close the tour, or advance.
     */
    public function overlayClickBehavior(): TourOverlayClickBehavior;

    /**
     * @return list<TourStep>
     */
    public function steps(): array;
}
