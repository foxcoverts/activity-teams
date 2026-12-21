<?php

namespace App\Tours;

use App\Models\User;
use App\Tours\Contracts\Tour;
use Illuminate\Support\Collection;
use Livewire\Component;
use LogicException;

final class TourRegistry
{
    /**
     * @param  list<class-string<Tour>>  $tourClasses
     */
    public function __construct(
        private array $tourClasses = [],
    ) {}

    /**
     * @param  list<class-string<Tour>>  $tourClasses
     */
    public function setTours(array $tourClasses): void
    {
        $this->tourClasses = $tourClasses;
    }

    /**
     * Merge tour classes into the registry (deduped). Panel plugins boot in sequence;
     * each must add rather than replace so Help keeps a cross-panel catalogue.
     *
     * @param  list<class-string<Tour>>  $tourClasses
     */
    public function registerTours(array $tourClasses): void
    {
        $this->tourClasses = array_values(array_unique([
            ...$this->tourClasses,
            ...$tourClasses,
        ]));
    }

    /**
     * @return Collection<int, Tour>
     */
    public function all(): Collection
    {
        return collect($this->tourClasses)
            ->map(fn (string $class): Tour => $this->resolve($class))
            ->sortBy(fn (Tour $tour): string => sprintf('%05d-%s', $tour->rank(), $tour->key()))
            ->values();
    }

    public function find(string $key): ?Tour
    {
        return $this->all()->first(fn (Tour $tour): bool => $tour->key() === $key);
    }

    /**
     * @return Collection<int, Tour>
     */
    public function forPage(?string $pageClass): Collection
    {
        if ($pageClass === null || $pageClass === '') {
            return collect();
        }

        $navigator = resolve(TourNavigator::class);

        return $this->all()
            ->filter(fn (Tour $tour): bool => $navigator->matchesPage($tour, $pageClass))
            ->values();
    }

    /**
     * Unfinished tours for this page that can run now (auto-start / Help shortcut).
     *
     * @return Collection<int, Tour>
     */
    public function unplayedForPage(User $user, ?string $pageClass, TourCompletions $completions): Collection
    {
        return $this->unfinishedForPage($user, $pageClass, $completions)
            ->filter(fn (Tour $tour): bool => $tour->isAvailable($user, $pageClass))
            ->values();
    }

    /**
     * Unfinished tours for this page, including unavailable ones (Help catalogue).
     *
     * @return Collection<int, Tour>
     */
    public function unfinishedForPage(User $user, ?string $pageClass, TourCompletions $completions): Collection
    {
        return $this->forPage($pageClass)
            ->reject(fn (Tour $tour): bool => $completions->hasFinished($user, $tour->key()))
            ->values();
    }

    /**
     * @return Collection<int, Tour>
     */
    public function playedForPage(User $user, ?string $pageClass, TourCompletions $completions): Collection
    {
        return $this->forPage($pageClass)
            ->filter(fn (Tour $tour): bool => $completions->hasFinished($user, $tour->key()))
            ->values();
    }

    /**
     * @return Collection<int, Tour>
     */
    public function otherTours(User $user, ?string $pageClass): Collection
    {
        $pageKeys = $this->forPage($pageClass)->map->key()->all();

        return $this->all()
            ->filter(fn (Tour $tour): bool => $tour->isOffered($user))
            ->reject(fn (Tour $tour): bool => in_array($tour->key(), $pageKeys, true))
            ->values();
    }

    public function nextAutoStart(User $user, ?string $pageClass, TourCompletions $completions): ?Tour
    {
        if (! $user->tours_auto_start) {
            return null;
        }

        return $this->unplayedForPage($user, $pageClass, $completions)
            ->first(fn (Tour $tour): bool => $tour->autoStart() && $tour->isAvailable($user, $pageClass));
    }

    /**
     * @param  class-string<Tour>  $class
     */
    private function resolve(string $class): Tour
    {
        $tour = resolve($class);

        if (! $tour instanceof Tour) {
            throw new LogicException("{$class} must implement ".Tour::class);
        }

        return $tour;
    }

    public static function pageClassFromLivewire(?Component $component): ?string
    {
        if (! $component instanceof Component) {
            return null;
        }

        return $component::class;
    }
}
