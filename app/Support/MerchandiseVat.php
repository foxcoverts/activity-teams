<?php

namespace App\Support;

use App\Enums\MerchandiseVatTreatment;
use Illuminate\Support\Number;

final class MerchandiseVat
{
    public static function rate(): float
    {
        return (float) config('merchandise.vat_rate', 0.20);
    }

    /**
     * VAT on a net (ex-VAT) amount at the configured standard rate.
     */
    public static function amount(float $net): float
    {
        return round($net * self::rate(), 2);
    }

    /**
     * Gross (inc-VAT) amount from a net catalogue price.
     */
    public static function gross(float $net): float
    {
        return round($net + self::amount($net), 2);
    }

    /**
     * VAT portion embedded in a gross (inc-VAT) amount.
     */
    public static function includedInGross(float $gross): float
    {
        $rate = self::rate();

        if ($rate <= 0 || $gross <= 0) {
            return 0.0;
        }

        return round($gross * $rate / (1 + $rate), 2);
    }

    /**
     * Summariser / mail row label for VAT already included in line totals.
     */
    public static function includedRowLabel(): string
    {
        $percent = rtrim(rtrim(number_format(self::rate() * 100, 2, '.', ''), '0'), '.');

        return __('Includes VAT (:percent%)', ['percent' => $percent]);
    }

    /**
     * Member-facing amount from a catalogue entry under the given treatment.
     */
    public static function memberFacingAmount(float $catalogueAmount, MerchandiseVatTreatment $treatment): float
    {
        return $treatment->addsVat()
            ? self::gross($catalogueAmount)
            : round($catalogueAmount, 2);
    }

    /**
     * Plain GBP money label for shop, order and treasurer copy.
     */
    public static function formatCurrency(float $amount): string
    {
        return Number::currency($amount, 'GBP', 'en_GB') ?: '£'.number_format($amount, 2);
    }

    /**
     * Member-facing shop/basket money label (always a plain currency string).
     */
    public static function formatMemberPrice(float $catalogueAmount, MerchandiseVatTreatment $treatment): string
    {
        return self::formatCurrency(self::memberFacingAmount($catalogueAmount, $treatment));
    }

    /**
     * Format a catalogue amount with an optional VAT suffix for manager UI.
     * Zero amounts stay bare.
     */
    public static function formatCataloguePrice(float $amount, MerchandiseVatTreatment $treatment): string
    {
        $formatted = self::formatCurrency($amount);
        $suffix = $treatment->catalogueSuffix();

        if ($suffix === null || round($amount, 2) === 0.0) {
            return $formatted;
        }

        return $formatted.' '.$suffix;
    }
}
