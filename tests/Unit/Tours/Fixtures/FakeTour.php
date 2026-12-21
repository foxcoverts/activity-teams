<?php

declare(strict_types=1);

namespace Tests\Unit\Tours\Fixtures;

use App\Models\User;
use App\Tours\Contracts\Tour;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;

class FakeTour implements Tour
{
    /**
     * @param  list<mixed>  $keywords
     * @param  list<class-string>  $pages
     * @param  list<TourStep>  $steps
     */
    public function __construct(
        private readonly string $key = 'fake.tour',
        private readonly int $rank = 100,
        private readonly string $label = 'Fake tour',
        private readonly array $keywords = [],
        private readonly array $pages = [],
        private readonly array $steps = [],
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function rank(): int
    {
        return $this->rank;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function keywords(): array
    {
        return $this->keywords;
    }

    public function pages(): array
    {
        return $this->pages;
    }

    public function autoStart(): bool
    {
        return false;
    }

    public function isOffered(User $user): bool
    {
        return true;
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        return true;
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    public function steps(): array
    {
        return $this->steps;
    }
}
