<?php

namespace App\Tours;

use App\Models\User;
use App\Tours\Contracts\Tour;

final readonly class HelpCatalogue
{
    public function __construct(
        private TourRegistry $registry,
        private TourCompletions $completions,
        private TourNavigator $navigator,
    ) {}

    /**
     * @return array{
     *     unplayed: list<array{key: string, label: string, available: bool, unavailableHint: ?string, recoveryUrl: ?string, recoveryLabel: string}>,
     *     played: list<array{key: string, label: string, available: bool, unavailableHint: ?string, recoveryUrl: ?string, recoveryLabel: string}>,
     *     other: list<array{key: string, label: string, url: ?string, finished: bool, available: bool, unavailableHint: ?string, recoveryUrl: ?string, recoveryLabel: string}>,
     * }
     */
    public function viewData(User $user, ?string $pageClass): array
    {
        $finishedKeys = $this->completions->forUser($user)->keys()->all();

        return [
            'unplayed' => $this->registry->unfinishedForPage($user, $pageClass, $this->completions)
                ->filter(fn (Tour $tour): bool => $tour->isOffered($user))
                ->map(fn (Tour $tour): array => $this->tourRow($tour, $user, $pageClass))
                ->values()
                ->all(),
            'played' => $this->registry->playedForPage($user, $pageClass, $this->completions)
                ->filter(fn (Tour $tour): bool => $tour->isOffered($user))
                ->map(fn (Tour $tour): array => $this->tourRow($tour, $user, $pageClass))
                ->values()
                ->all(),
            'other' => $this->registry->otherTours($user, $pageClass)
                ->map(fn (Tour $tour): array => [
                    ...$this->tourRow($tour, $user, $pageClass),
                    'url' => $this->navigator->tourUrl($tour, $user, $pageClass),
                    'finished' => in_array($tour->key(), $finishedKeys, true),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     available: bool,
     *     unavailableHint: ?string,
     *     recoveryUrl: ?string,
     *     recoveryLabel: string,
     * }
     */
    public function tourRow(Tour $tour, User $user, ?string $pageClass): array
    {
        $available = $tour->isAvailable($user, $pageClass);

        return [
            'key' => $tour->key(),
            'label' => $tour->label(),
            'available' => $available,
            'unavailableHint' => $available ? null : $this->navigator->unavailableHint($tour, $user, $pageClass),
            'recoveryUrl' => $available ? null : $this->navigator->recoveryUrl($tour, $user, $pageClass),
            'recoveryLabel' => $this->navigator->recoveryLabel($tour),
        ];
    }
}
