<?php

namespace App\Support;

use App\Enums\MerchandiseOrderStatus;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseOrder;
use Illuminate\Support\Collection;

final class MerchandiseReopenDiff
{
    public const string Identical = 'identical';

    public const string SafeOnly = 'safe_only';

    public const string NeedsLook = 'needs_look';

    /**
     * @param  Collection<int, MerchandiseBasketLine>  $basketLines
     * @return self::Identical|self::SafeOnly|self::NeedsLook
     */
    public static function classify(MerchandiseOrder $order, Collection $basketLines): string
    {
        $order->loadMissing('lines');

        /** @var array<string, int> $orderQtyByFingerprint */
        $orderQtyByFingerprint = [];

        foreach ($order->lines as $line) {
            $fingerprint = MerchandiseOrderLineFingerprint::forOrderLine($line);
            $orderQtyByFingerprint[$fingerprint] = ($orderQtyByFingerprint[$fingerprint] ?? 0) + (int) $line->quantity;
        }

        /** @var array<string, int> $basketQtyByFingerprint */
        $basketQtyByFingerprint = [];

        foreach ($basketLines as $line) {
            $fingerprint = MerchandiseOrderLineFingerprint::forBasketLine($line);
            $basketQtyByFingerprint[$fingerprint] = ($basketQtyByFingerprint[$fingerprint] ?? 0) + (int) $line->quantity;
        }

        if ($orderQtyByFingerprint === $basketQtyByFingerprint) {
            return self::Identical;
        }

        $prior = $order->amendingFromStatus();

        if ($prior !== MerchandiseOrderStatus::Approved) {
            return self::NeedsLook;
        }

        foreach ($basketQtyByFingerprint as $fingerprint => $qty) {
            if (! array_key_exists($fingerprint, $orderQtyByFingerprint)) {
                return self::NeedsLook;
            }

            if ($qty > $orderQtyByFingerprint[$fingerprint]) {
                return self::NeedsLook;
            }
        }

        return self::SafeOnly;
    }
}
