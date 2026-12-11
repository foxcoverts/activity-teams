<?php

namespace App\Support;

use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseOrderLine;

final class MerchandiseOrderLineFingerprint
{
    public static function forOrderLine(MerchandiseOrderLine $line): string
    {
        return self::make(
            (string) $line->merchandise_item_id,
            (string) $line->merchandise_item_variant_id,
            $line->personalisationSnapshot(),
        );
    }

    public static function forBasketLine(MerchandiseBasketLine $line): string
    {
        return self::make(
            (string) $line->merchandise_item_id,
            (string) $line->merchandise_item_variant_id,
            $line->personalisationSnapshot(),
        );
    }

    /**
     * @param  list<array{key: string, label: string, value: string, surcharge?: ?string}>  $personalisation
     */
    public static function make(string $itemId, string $variantId, array $personalisation): string
    {
        return hash('xxh128', json_encode([
            'item' => $itemId,
            'variant' => $variantId,
            'personalisation' => MerchandisePersonalisation::fingerprint($personalisation),
        ], JSON_THROW_ON_ERROR));
    }
}
