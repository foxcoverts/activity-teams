<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

final class MerchandiseMoneyInput
{
    /**
     * Sterling money field. Uses type=text so trailing pence stay visible;
     * native number inputs drop insignificant zeros (3.50 → 3.5).
     */
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('£')
            ->type('text')
            ->inputMode('decimal')
            ->extraAlpineAttributes([
                'x-on:blur' => <<<'JS'
                    if ($el.value === '' || Number.isNaN(Number($el.value))) {
                        return
                    }

                    const formatted = Number($el.value).toFixed(2)

                    if ($el.value !== formatted) {
                        $el.value = formatted
                        $el.dispatchEvent(new Event('input', { bubbles: true }))
                    }
                JS,
            ])
            ->formatStateUsing(fn (mixed $state): ?string => self::formatState($state))
            ->dehydrateStateUsing(fn (mixed $state): ?string => self::formatState($state))
            ->live(onBlur: true)
            ->afterStateUpdated(function (TextInput $component, mixed $state): void {
                $formatted = self::formatState($state);

                if ($formatted !== null && (string) $state !== $formatted) {
                    $component->state($formatted);
                }
            });
    }

    public static function formatState(mixed $state): ?string
    {
        if ($state === null || $state === '') {
            return null;
        }

        if (! is_numeric($state)) {
            return null;
        }

        return number_format((float) $state, 2, '.', '');
    }
}
