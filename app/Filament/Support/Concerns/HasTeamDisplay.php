<?php

declare(strict_types=1);

namespace App\Filament\Support\Concerns;

use App\Filament\Support\TeamIdentity;
use App\Models\Team;
use Closure;
use Illuminate\Contracts\Support\Htmlable;

trait HasTeamDisplay
{
    protected int|Closure|null $teamSize = null;

    protected bool|Closure $showHeading = true;

    protected int $defaultTeamSize = 32;

    public function size(int|Closure $size): static
    {
        $this->teamSize = $size;

        return $this;
    }

    public function heading(bool|Closure $condition = true): static
    {
        $this->showHeading = $condition;

        return $this;
    }

    public function showsHeading(): bool
    {
        return (bool) $this->evaluate($this->showHeading);
    }

    public function resolveTeam(): ?Team
    {
        return TeamIdentity::resolve(
            $this->getState(),
            $this->getRecord(),
            $this->getRelatedRecord(),
        );
    }

    public function getTeamSize(): int
    {
        if ($this->teamSize !== null) {
            return (int) $this->evaluate($this->teamSize);
        }

        return $this->defaultTeamSize;
    }

    /**
     * Auto-tooltip the name only when the heading is never shown.
     */
    protected function teamTooltip(string $heading): string|Htmlable|null
    {
        if (filled($explicit = $this->getTooltip())) {
            return $explicit;
        }

        if (! $this->showsHeading()) {
            return $heading;
        }

        return null;
    }

    protected function teamHeading(Team $team): string
    {
        return $team->name;
    }

    protected function teamAvatarUrl(Team $team): ?string
    {
        return $team->getFilamentAvatarUrl();
    }
}
