<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum InboxReadState: string implements HasIcon, HasLabel
{
    case Unread = 'unread';
    case Read = 'read';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unread => __('Unread'),
            self::Read => __('Read'),
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Unread => Heroicon::OutlinedEnvelope,
            self::Read => Heroicon::OutlinedEnvelopeOpen,
        };
    }
}
