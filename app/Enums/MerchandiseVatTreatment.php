<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum MerchandiseVatTreatment: string implements HasDescription, HasLabel
{
    case NoVat = 'no_vat';
    case IncVat = 'inc_vat';
    case PlusVat = 'plus_vat';

    public function getLabel(): string
    {
        return match ($this) {
            self::NoVat => __('No VAT'),
            self::IncVat => __('Inc VAT'),
            self::PlusVat => __('Plus VAT'),
        };
    }

    public function getDescription(): ?string
    {
        return match ($this) {
            self::NoVat => __('Price as entered; no VAT on member orders.'),
            self::IncVat => __('Price already includes VAT; shown as entered.'),
            self::PlusVat => __('Price is exclusive; members see the gross amount.'),
        };
    }

    /**
     * Whether catalogue amounts are exclusive and need grossing-up for members.
     */
    public function addsVat(): bool
    {
        return $this === self::PlusVat;
    }

    /**
     * Whether member-facing amounts embed VAT (inc or plus after gross-up).
     */
    public function includesVat(): bool
    {
        return $this === self::IncVat || $this === self::PlusVat;
    }

    /**
     * Short suffix for manager catalogue money, e.g. "plus VAT" / "inc VAT".
     */
    public function catalogueSuffix(): ?string
    {
        return match ($this) {
            self::NoVat => null,
            self::IncVat => __('inc VAT'),
            self::PlusVat => __('plus VAT'),
        };
    }
}
