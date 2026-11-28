<?php

declare(strict_types=1);

namespace App\Enums;

enum MerchandiseLineIssue: string
{
    case Ghost = 'ghost';
    case VariantUnavailable = 'variant_unavailable';
    case PersonalisationInvalid = 'personalisation_invalid';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ghost => __('This item is no longer available in the shop.'),
            self::VariantUnavailable => __('This size or option is no longer available.'),
            self::PersonalisationInvalid => __('Personalisation needs updating.'),
        };
    }

    public function blocksBasketSubmit(): bool
    {
        return true;
    }
}
