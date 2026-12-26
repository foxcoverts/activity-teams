<?php

declare(strict_types=1);

namespace App\Filament\Support\Tables;

use App\Filament\Support\Concerns\HasTeamDisplay;
use App\Models\Team;
use Filament\Support\Components\Contracts\HasEmbeddedView;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Js;

class TeamColumn extends Column implements HasEmbeddedView
{
    use HasTeamDisplay;

    public function toEmbeddedHtml(): string
    {
        $team = $this->resolveTeam();
        $alignment = $this->getAlignment();

        $attributes = $this->getExtraAttributeBag()
            ->class([
                'fi-ta-team',
                'fi-inline' => $this->isInline(),
                ($alignment instanceof Alignment) ? "fi-align-{$alignment->value}" : (is_string($alignment) ? $alignment : ''),
            ]);

        if (! $team instanceof Team) {
            $placeholder = $this->getPlaceholder();

            if (! $this->showsHeading() || blank($placeholder)) {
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

        $avatarUrl = $this->teamAvatarUrl($team);
        $heading = $this->teamHeading($team);
        $size = $this->getTeamSize();
        $showHeading = $this->showsHeading();
        $tooltip = $this->teamTooltip($heading);
        $tooltipJson = filled($tooltip)
            ? '{
                    content: '.Js::from($tooltip).',
                    theme: $store.theme,
                    allowHTML: '.Js::from($tooltip instanceof Htmlable).',
                }'
            : null;
        $tooltipOnAvatar = filled($tooltipJson) && ! $showHeading && filled($avatarUrl);

        $attributes = $attributes->merge([
            'x-tooltip' => $tooltipOnAvatar ? null : $tooltipJson,
        ], escape: false);

        ob_start(); ?>

        <div <?= $attributes->toHtml() ?>>
            <?php if (filled($avatarUrl)) { ?>
                <img
                    src="<?= e($avatarUrl) ?>"
                    alt="<?= e($heading) ?>"
                    class="shrink-0 rounded-md object-cover"
                    style="height: <?= e((string) $size) ?>px; width: <?= e((string) $size) ?>px"
                    <?php if ($tooltipOnAvatar) { ?>
                        x-tooltip="<?= e($tooltipJson) ?>"
                    <?php } ?>
                />
            <?php } ?>

            <?php if ($showHeading) { ?>
                <div class="min-w-0">
                    <span class="fi-ta-team-heading">
                        <?= e($heading) ?>
                    </span>
                </div>
            <?php } ?>
        </div>

        <?php return (string) ob_get_clean();
    }
}
