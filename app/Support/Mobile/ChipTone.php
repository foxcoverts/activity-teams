<?php

namespace App\Support\Mobile;

use Filament\Support\Colors\Color;
use Illuminate\View\ComponentAttributeBag;

/**
 * Soft chip colours for `/m` lists and booking detail (Palette / BrandColor arrays).
 */
final class ChipTone
{
    /**
     * @param  array<int, string>  $color
     * @return array{bg: string, fg: string, fg_dark: string, accent: string}|null
     */
    public static function vars(array $color): ?array
    {
        $bg = $color[50] ?? $color[100] ?? null;
        $fg = $color[700] ?? $color[600] ?? $color[500] ?? null;
        $fgDark = $color[400] ?? $color[300] ?? $fg;
        $accent = $color[400] ?? $color[500] ?? $fg;

        if (! is_string($bg) || ! is_string($fg) || ! is_string($fgDark) || ! is_string($accent)) {
            return null;
        }

        return [
            'bg' => Color::convertToHex($bg),
            'fg' => Color::convertToHex($fg),
            'fg_dark' => Color::convertToHex($fgDark),
            'accent' => Color::convertToHex($accent),
        ];
    }

    /**
     * Full CSS declarations for Laravel {@see ComponentAttributeBag::style()}.
     *
     * Keys-as-properties are wrong here: Arr::toCssStyles keeps the key and drops the value.
     *
     * @param  array<int, string>|null  $color
     */
    public static function style(?array $color): ?string
    {
        if ($color === null || $color === []) {
            return null;
        }

        $vars = self::vars($color);

        if ($vars === null) {
            return null;
        }

        return sprintf(
            '--mobile-chip-bg: %s; --mobile-chip-fg: %s; --mobile-chip-fg-dark: %s; --mobile-chip-accent: %s',
            $vars['bg'],
            $vars['fg'],
            $vars['fg_dark'],
            $vars['accent'],
        );
    }
}
