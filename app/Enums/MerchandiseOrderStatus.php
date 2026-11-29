<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Palette;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum MerchandiseOrderStatus: string implements HasColor, HasIcon, HasLabel
{
    case Submitted = 'submitted';
    case Amending = 'amending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            // Member-facing: “submitted” is a system event; they care that acceptance is pending.
            self::Submitted => __('Pending acceptance'),
            self::Amending => __('Being amended'),
            self::Accepted => __('Accepted'),
            self::Declined => __('Declined'),
            self::Cancelled => __('Cancelled'),
        };
    }

    /**
     * @return array<int, string>
     */
    public function getColor(): array
    {
        return match ($this) {
            self::Submitted, self::Amending => Palette::uncertain(),
            self::Accepted => Palette::positive(),
            self::Declined, self::Cancelled => Palette::destructive(),
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Submitted => Heroicon::OutlinedClock,
            self::Amending => Heroicon::OutlinedPencilSquare,
            self::Accepted => Heroicon::OutlinedCheckCircle,
            self::Declined => Heroicon::OutlinedNoSymbol,
            self::Cancelled => Heroicon::OutlinedXCircle,
        };
    }
}
