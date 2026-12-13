<?php

namespace App\Filament\Support\Forms;

use App\Enums\WeatherCondition;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Blade;

use function Filament\Support\get_color_css_variables;

class WeatherConditionSelect extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->native(false)
            ->allowHtml()
            ->options(fn (): array => collect(WeatherCondition::cases())->mapWithKeys(fn (WeatherCondition $condition): array => [
                $condition->value => Blade::render(<<<'BLADE'
                    <div class="flex items-center gap-2" style="{{ $vars }}">
                        <x-filament::icon :icon="$condition->getIcon()" class="size-5 shrink-0" style="color: var(--color-500);" />
                        <span>{{ $condition->getLabel() }}</span>
                    </div>
                BLADE, ['condition' => $condition, 'vars' => get_color_css_variables($condition->getColor(), [500])]),
            ])->all());
    }
}
