<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CommentVia: string implements HasLabel
{
    case App = 'app';
    case Email = 'email';
    case Imip = 'imip';

    public function getLabel(): string
    {
        return match ($this) {
            self::App => __('in app'),
            self::Email => __('by email'),
            self::Imip => __('by calendar'),
        };
    }

    public function showsInThreadMeta(): bool
    {
        return $this !== self::App;
    }
}
