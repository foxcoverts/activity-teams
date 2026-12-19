<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Palette;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum MerchandiseAvailability: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Available = 'available';
    case Mothballed = 'mothballed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Available => __('Available'),
            self::Mothballed => __('Mothballed'),
        };
    }

    /**
     * @return array<int, string>
     */
    public function getColor(): array
    {
        return match ($this) {
            self::Draft => Palette::draft(),
            self::Available => Palette::positive(),
            self::Mothballed => Palette::neutral(),
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::OutlinedPencilSquare,
            self::Available => Heroicon::OutlinedCheckCircle,
            self::Mothballed => Heroicon::OutlinedArchiveBox,
        };
    }
}
