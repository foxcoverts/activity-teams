<?php

declare(strict_types=1);

namespace App\Filament\Support\Tables;

use App\Filament\Support\Concerns\HasTeamDisplay;
use App\Models\Team;
use Closure;
use Filament\Actions\Action;
use Filament\Support\Components\Contracts\HasEmbeddedView;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;

class TeamStackedColumn extends Column implements HasEmbeddedView
{
    use HasTeamDisplay;

    protected int|Closure|null $stackLimit = 3;

    protected int|Closure|null $stackRing = 2;

    protected int|Closure|null $stackOverlap = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disabledClick(fn (): bool => $this->resolveTeams()->count() < 2);

        $this->action($this->teamStackAction());
    }

    public function limit(int|Closure|null $limit = 3): static
    {
        $this->stackLimit = $limit;

        return $this;
    }

    public function getLimit(): ?int
    {
        return $this->evaluate($this->stackLimit);
    }

    public function ring(int|Closure|null $ring): static
    {
        $this->stackRing = $ring;

        return $this;
    }

    public function getRing(): ?int
    {
        return $this->evaluate($this->stackRing);
    }

    public function overlap(int|Closure|null $overlap): static
    {
        $this->stackOverlap = $overlap;

        return $this;
    }

    public function getOverlap(): ?int
    {
        return $this->evaluate($this->stackOverlap);
    }

    public function toEmbeddedHtml(): string
    {
        $teams = $this->resolveTeams();
        $alignment = $this->getAlignment();

        $attributes = $this->getExtraAttributeBag()
            ->class([
                'fi-ta-team-stack',
                'fi-inline' => $this->isInline(),
                ($alignment instanceof Alignment) ? "fi-align-{$alignment->value}" : (is_string($alignment) ? $alignment : ''),
            ]);

        if ($teams->isEmpty()) {
            $placeholder = $this->getPlaceholder();

            if (blank($placeholder)) {
                return '<div '.$attributes->toHtml().'></div>';
            }

            ob_start(); ?>

            <div <?= $attributes->toHtml() ?>>
                <p class="fi-ta-placeholder">
                    <?= e($placeholder) ?>
                </p>
            </div>

            <?php return (string) ob_get_clean();
        }

        if ($teams->count() === 1) {
            return $this->toSingleTeamHtml($teams->first());
        }

        $limit = $this->getLimit() ?? $teams->count();
        $overflow = ($limit && $teams->count() > $limit)
            ? ($teams->count() - $limit)
            : 0;
        $visible = $overflow > 0
            ? $teams->take($limit)
            : $teams;

        ob_start(); ?>

        <div <?= $attributes->toHtml() ?>>
            <?= view('filament.support.team-stack-faces', [
                'teams' => $this->teamStackItems($visible),
                'overflow' => $overflow,
                'size' => $this->getTeamSize(),
                'ring' => $this->getRing(),
                'overlap' => $this->getOverlap() ?? 2,
            ])->render() ?>
        </div>

        <?php return (string) ob_get_clean();
    }

    /**
     * @return Collection<int, Team>
     */
    public function resolveTeams(): Collection
    {
        $related = $this->normalizeTeams($this->getRelatedRecords());

        if ($related->isNotEmpty()) {
            return $related;
        }

        return $this->normalizeTeams($this->getState());
    }

    /**
     * @return Collection<int, Team>
     */
    public function resolveTeamsFrom(?Model $record): Collection
    {
        if (! $record instanceof Model) {
            return collect();
        }

        $relationshipName = $this->teamStackRelationshipName();

        if ($relationshipName === '' || ! $record->isRelation($relationshipName)) {
            return collect();
        }

        return $this->normalizeTeams($record->getRelationValue($relationshipName));
    }

    protected function teamStackAction(): Action
    {
        $actionName = 'teamStack_'.str($this->getName())->replace('.', '_');

        return Action::make($actionName)
            ->modalHeading(fn (): Htmlable|string => $this->getLabel())
            ->modalContent(function (Model $record): View {
                return view('filament.support.team-stack-list', [
                    'teams' => $this->resolveTeamsFrom($record),
                ]);
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'));
    }

    protected function toSingleTeamHtml(Team $team): string
    {
        $avatarUrl = $this->teamAvatarUrl($team);
        $heading = $this->teamHeading($team);
        $size = $this->getTeamSize();
        $alignment = $this->getAlignment();

        $attributes = $this->getExtraAttributeBag()
            ->class([
                'fi-ta-team',
                'fi-inline' => $this->isInline(),
                ($alignment instanceof Alignment) ? "fi-align-{$alignment->value}" : (is_string($alignment) ? $alignment : ''),
            ]);

        ob_start(); ?>

        <div <?= $attributes->toHtml() ?>>
            <?php if (filled($avatarUrl)) { ?>
                <img
                    src="<?= e($avatarUrl) ?>"
                    alt="<?= e($heading) ?>"
                    class="shrink-0 rounded-md object-cover"
                    style="height: <?= e((string) $size) ?>px; width: <?= e((string) $size) ?>px"
                />
            <?php } ?>

            <div class="min-w-0">
                <span class="fi-ta-team-heading">
                    <?= e($heading) ?>
                </span>
            </div>
        </div>

        <?php return (string) ob_get_clean();
    }

    /**
     * @param  Collection<int, Team>  $teams
     * @return list<array{name: string, avatar_url: ?string}>
     */
    protected function teamStackItems(Collection $teams): array
    {
        return $teams
            ->map(fn (Team $team): array => [
                'name' => $team->name,
                'avatar_url' => $team->getFilamentAvatarUrl(),
            ])
            ->values()
            ->all();
    }

    protected function teamStackRelationshipName(): string
    {
        $name = $this->getName();

        if (str($name)->contains('.')) {
            return (string) str($name)->before('.');
        }

        return $name;
    }

    /**
     * @return Collection<int, Team>
     */
    protected function normalizeTeams(mixed $state): Collection
    {
        if ($state instanceof Team) {
            return collect([$state]);
        }

        if ($state instanceof Enumerable) {
            $state = $state->all();
        }

        if (! is_array($state)) {
            return collect();
        }

        return collect($state)
            ->filter(fn (mixed $team): bool => $team instanceof Team)
            ->values();
    }
}
