<?php

declare(strict_types=1);

namespace App\Filament\Support\Infolists;

use App\Filament\Support\Concerns\HasTeamDisplay;
use App\Models\Team;
use Filament\Infolists\Components\Entry;
use Filament\Support\Components\Contracts\HasEmbeddedView;
use Filament\Support\Enums\Alignment;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Js;

use function Filament\Support\generate_href_html;

class TeamEntry extends Entry implements HasEmbeddedView
{
    use HasTeamDisplay;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defaultTeamSize = 40;
    }

    public function toEmbeddedHtml(): string
    {
        $team = $this->resolveTeam();
        $alignment = $this->getAlignment();

        $attributes = $this->getExtraAttributeBag()
            ->class([
                'fi-in-team',
                ($alignment instanceof Alignment) ? "fi-align-{$alignment->value}" : (is_string($alignment) ? $alignment : ''),
            ]);

        if (! $team instanceof Team) {
            $placeholder = $this->getPlaceholder();

            if (blank($placeholder)) {
                return $this->wrapEmbeddedHtml('<div '.$attributes->toHtml().'></div>');
            }

            ob_start(); ?>

            <div <?= $attributes->toHtml() ?>>
                <p class="fi-in-placeholder">
                    <?= e($placeholder) ?>
                </p>
            </div>

            <?php return $this->wrapEmbeddedHtml((string) ob_get_clean());
        }

        $size = $this->getTeamSize();
        $avatarUrl = $this->teamAvatarUrl($team);
        $heading = $this->teamHeading($team);
        $url = $this->getUrl();
        $shouldOpenUrlInNewTab = $this->shouldOpenUrlInNewTab();
        $tooltip = $this->getTooltip();
        $linkInside = filled($url) && $this->hasStateBasedUrls();

        $attributes = $attributes->merge([
            'x-tooltip' => filled($tooltip)
                ? '{
                    content: '.Js::from($tooltip).',
                    theme: $store.theme,
                    allowHTML: '.Js::from($tooltip instanceof Htmlable).',
                }'
                : null,
        ], escape: false);

        ob_start(); ?>

        <div <?= $attributes->toHtml() ?>>
            <div class="flex items-center gap-3">
                <?php if (filled($avatarUrl)) { ?>
                    <?php if ($linkInside) { ?>
                        <a <?= generate_href_html($url, $shouldOpenUrlInNewTab)->toHtml() ?> class="shrink-0">
                            <img
                                src="<?= e($avatarUrl) ?>"
                                alt="<?= e($heading) ?>"
                                class="rounded-md"
                                style="height: <?= e((string) $size) ?>px; width: <?= e((string) $size) ?>px; max-width: none"
                            />
                        </a>
                    <?php } else { ?>
                        <img
                            src="<?= e($avatarUrl) ?>"
                            alt="<?= e($heading) ?>"
                            class="shrink-0 rounded-md"
                            style="height: <?= e((string) $size) ?>px; width: <?= e((string) $size) ?>px; max-width: none"
                        />
                    <?php } ?>
                <?php } ?>

                <div class="min-w-0">
                    <?php if ($linkInside) { ?>
                        <a <?= generate_href_html($url, $shouldOpenUrlInNewTab)->toHtml() ?> class="fi-in-team-heading">
                            <?= e($heading) ?>
                        </a>
                    <?php } else { ?>
                        <span class="fi-in-team-heading">
                            <?= e($heading) ?>
                        </span>
                    <?php } ?>
                </div>
            </div>
        </div>

        <?php return $this->wrapEmbeddedHtml((string) ob_get_clean());
    }
}
