<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Palette;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum MerchandiseOrderLineFulfilmentStatus: string implements HasColor, HasIcon, HasLabel
{
    case AwaitingOrder = 'awaiting_order';
    case OnOrder = 'on_order';
    case ReadyToPick = 'ready_to_pick';
    case HandedOver = 'handed_over';

    public function getLabel(): string
    {
        return match ($this) {
            self::AwaitingOrder => __('Awaiting order'),
            self::OnOrder => __('On order'),
            self::ReadyToPick => __('Ready to pick'),
            self::HandedOver => __('Handed over'),
        };
    }

    /**
     * @return array<int, string>
     */
    public function getColor(): array
    {
        return match ($this) {
            self::AwaitingOrder => Palette::uncertain(),
            self::OnOrder => Palette::informative(),
            self::ReadyToPick => Palette::positive(),
            self::HandedOver => Palette::neutral(),
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::AwaitingOrder => Heroicon::OutlinedClock,
            self::OnOrder => Heroicon::OutlinedTruck,
            self::ReadyToPick => Heroicon::OutlinedArchiveBox,
            self::HandedOver => Heroicon::OutlinedCheckCircle,
        };
    }
}
